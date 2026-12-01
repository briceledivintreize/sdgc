# 19 — Modèle de données

*Cahier §14 (modèle de données initial), §23.4 (« modèle de données »). Les détails et les règles de chaque domaine se trouvent dans les documents de phase ([05](05-roles-permissions.md) à [15](15-donnees-personnelles.md)). L'annexe liste chaque table et ses colonnes, telles qu'elles existent dans la base migrée.*

## 1. Principes

- **PostgreSQL 18**. Identifiants **UUIDv7** générés par l'application : ordonnés dans le temps et générables hors ligne, pour l'Edge (§12.4).
- **Multi-tenant** : toute donnée d'établissement porte `organization_id` et `establishment_id`.
  - Des **clés étrangères composites** (`establishment_id`, `id`) empêchent, au niveau de la base, de rattacher une table, une commande ou un paiement à un autre établissement.
  - Le code filtre en plus chaque requête par le contexte de l'établissement (`BelongsToEstablishment`).
- **Montants** en entiers, dans l'unité mineure de la devise de l'établissement : jamais de flottant. **Quantités de stock** en millièmes entiers.
- **Contraintes en base** : statuts (`CHECK`), montants positifs, unicité (numéros, idempotence, nom de stock). Le serveur fait autorité, la base aussi.
- **Ajout seul** pour ce qui fait foi :
  - historique des commandes (`order_status_history`), journal des événements (`sync_events`) ;
  - paiements et remboursements, mouvements de caisse et de stock ;
  - journal d'audit.

  On corrige par une nouvelle écriture, jamais en modifiant l'ancienne.
- **Données personnelles des clients** : minimales, anonymisées à l'échéance ou sur demande (docs/15).

## 2. Les domaines et leurs liens

| Domaine | Tables principales | Liens essentiels |
|---|---|---|
| Identité et accès | `users`, `roles`, `permissions`, `role_permissions`, `user_roles`, `invitations` | un rôle porte des permissions ; un utilisateur reçoit des rôles **par établissement** |
| Organisations | `organizations`, `establishments`, `organization_members`, `establishment_members` | une organisation (propriétaire) possède des établissements ; chacun a ses réglages (`settings`, JSON), sa devise, son fuseau, son pays |
| Salle et QR | `areas`, `service_tables`, `table_sessions`, `table_qr_tokens`, `customer_sessions`, `service_requests` | zone → tables → sessions de table ; un QR actif par table et par type : jeton retrouvé par son empreinte, conservé chiffré pour être réimprimé (R32) ; une session client par téléphone, rattachée à la table et à sa session |
| Catalogue | `categories`, `products`, `product_option_groups`, `product_options`, `product_availability_windows`, `product_area_restrictions`, `preparation_stations`, `tax_rules`, `catalog_versions` | produit → catégorie, poste, taxe ; options en groupes ; version du catalogue incrémentée à chaque modification du menu (R64) |
| Commandes | `orders`, `order_items`, `order_status_history`, `order_number_counters`, `preparation_tickets`, `station_assignments`, `delivery_assignments`, `order_issues` | commande → table, session de table, session client ; lignes avec **instantané** des prix, options et taxes ; un ticket par poste ; numéro par journée d'exploitation |
| Finance | `invoices`, `invoice_orders`, `invoice_number_counters`, `payments`, `refunds`, `cash_sessions`, `cash_movements` | addition ↔ commandes (par commande, par table, partagée) ; paiements idempotents ; remboursement → paiement ; caisse avec mouvements et écart |
| Communication | `notifications`, `conversations`, `messages` | une conversation par commande ; notifications par destinataire |
| Stocks | `stock_items`, `stock_movements`, `stock_counts`, `stock_count_lines` | mouvements en ajout seul ; inventaires avec quantités attendues et comptées |
| Synchronisation | `sync_events` | événement métier, nœud d'origine, clé d'idempotence, statut de synchronisation (Edge, Phase 10) |
| Exploitation | `backup_runs`, `retention_runs`, `audit_logs` | journaux des sauvegardes, de la conservation des données et des actions sensibles |

## 3. Cycle de vie d'une commande, côté données

1. **Scan** : `customer_sessions` (jeton haché, table, session de table).
2. **Envoi** : `orders`, avec un statut et une clé d'idempotence unique. Puis :
   - `order_items`, avec les prix, options et taxes figés au moment de l'envoi ;
   - `order_status_history` ;
   - `sync_events` (`OrderSubmitted`) ;
   - le numéro du jour, dans `order_number_counters`.
3. **Acceptation** : `preparation_tickets`, un ticket par poste. Les lignes avancent séparément.
4. **Service** : `delivery_assignments`, `order_issues`.
5. **Encaissement** : `invoices` ↔ `invoice_orders`, `payments`, `refunds` ; la caisse dans `cash_sessions` et `cash_movements`.
6. **Après 90 jours** : les colonnes `customer_*` passent à vide ; les montants restent (docs/15).

## Annexe — colonnes et clés étrangères

*Générée depuis la base migrée (`information_schema`) le 01/12/2026. « ? » : colonne facultative (NULL permis).*

### Identité et accès (IdentityAccess)

- **`users`** — `id` uuid, `name` varchar, `email`? varchar, `phone`? varchar, `email_verified_at`? timestamptz, `password` varchar, `status` varchar, `locale` varchar, `last_login_at`? timestamptz, `remember_token`? varchar, `created_at`? timestamptz, `updated_at`? timestamptz
- **`roles`** — `id` uuid, `organization_id`? uuid, `establishment_id`? uuid, `key` varchar, `name` varchar, `description`? varchar, `scope` varchar, `is_system` boolean, `created_at`? timestamptz, `updated_at`? timestamptz
  - clés étrangères : (organization_id, establishment_id) → establishments
- **`permissions`** — `key` varchar, `scope` varchar, `created_at`? timestamptz, `updated_at`? timestamptz
- **`role_permissions`** — `role_id` uuid, `permission_key` varchar
  - clés étrangères : (permission_key) → permissions; (role_id) → roles
- **`user_roles`** — `id` uuid, `user_id` uuid, `role_id` uuid, `organization_id` uuid, `establishment_id`? uuid, `granted_by`? uuid, `created_at`? timestamptz, `updated_at`? timestamptz
  - clés étrangères : (granted_by) → users; (organization_id) → organizations; (organization_id, establishment_id) → establishments; (role_id) → roles; (user_id) → users
- **`invitations`** — `id` uuid, `organization_id` uuid, `establishment_id` uuid, `email`? varchar, `phone`? varchar, `role_id` uuid, `token_hash` character, `invited_by` uuid, `expires_at` timestamptz, `accepted_at`? timestamptz, `accepted_by`? uuid, `revoked_at`? timestamptz, `created_at`? timestamptz, `updated_at`? timestamptz
  - clés étrangères : (accepted_by) → users; (invited_by) → users; (organization_id, establishment_id) → establishments; (role_id) → roles

### Organisations et établissements (Tenancy, Establishments)

- **`organizations`** — `id` uuid, `name` varchar, `slug` varchar, `owner_user_id` uuid, `status` varchar, `created_at`? timestamptz, `updated_at`? timestamptz
  - clés étrangères : (owner_user_id) → users
- **`organization_members`** — `id` uuid, `organization_id` uuid, `user_id` uuid, `status` varchar, `created_at`? timestamptz, `updated_at`? timestamptz
  - clés étrangères : (organization_id) → organizations; (user_id) → users
- **`establishments`** — `id` uuid, `organization_id` uuid, `name` varchar, `slug` varchar, `type` varchar, `address`? text, `timezone` varchar, `currency` character, `locale` varchar, `phone`? varchar, `status` varchar, `order_acceptance_status` varchar, `settings` jsonb, `created_at`? timestamptz, `updated_at`? timestamptz, `country`? character
  - clés étrangères : (organization_id) → organizations
- **`establishment_members`** — `id` uuid, `organization_id` uuid, `establishment_id` uuid, `user_id` uuid, `status` varchar, `created_at`? timestamptz, `updated_at`? timestamptz
  - clés étrangères : (organization_id, establishment_id) → establishments; (user_id) → users

### Audit (AuditSecurity)

- **`audit_logs`** — `id` uuid, `organization_id` uuid, `establishment_id`? uuid, `actor_user_id`? uuid, `action` varchar, `entity_type` varchar, `entity_id`? uuid, `before_snapshot`? jsonb, `after_snapshot`? jsonb, `ip_address`? varchar, `user_agent`? text, `created_at` timestamptz
  - clés étrangères : (actor_user_id) → users; (organization_id) → organizations; (organization_id, establishment_id) → establishments

### Salle et QR Codes (FloorManagement, QrAccess)

- **`areas`** — `id` uuid, `organization_id` uuid, `establishment_id` uuid, `name` varchar, `description`? varchar, `sort_order` integer, `status` varchar, `created_at`? timestamptz, `updated_at`? timestamptz
  - clés étrangères : (organization_id, establishment_id) → establishments
- **`service_tables`** — `id` uuid, `organization_id` uuid, `establishment_id` uuid, `area_id` uuid, `display_name` varchar, `table_type` varchar, `capacity` smallint, `status` varchar, `notes`? text, `sort_order` integer, `created_at`? timestamptz, `updated_at`? timestamptz
  - clés étrangères : (establishment_id, area_id) → areas; (organization_id, establishment_id) → establishments
- **`table_sessions`** — `id` uuid, `organization_id` uuid, `establishment_id` uuid, `table_id` uuid, `opened_by`? uuid, `closed_by`? uuid, `responsible_user_id`? uuid, `guest_count`? smallint, `status` varchar, `opened_at` timestamptz, `closed_at`? timestamptz, `created_at`? timestamptz, `updated_at`? timestamptz
  - clés étrangères : (closed_by) → users; (establishment_id, table_id) → service_tables; (opened_by) → users; (organization_id, establishment_id) → establishments; (responsible_user_id) → users
- **`table_qr_tokens`** — `id` uuid, `organization_id` uuid, `establishment_id` uuid, `table_id` uuid, `kind` varchar, `public_token_hash` character, `token_encrypted` text, `token_version` integer, `status` varchar, `generated_by`? uuid, `generated_at` timestamptz, `printed_at`? timestamptz, `revoked_at`? timestamptz, `created_at`? timestamptz, `updated_at`? timestamptz
  - clés étrangères : (establishment_id, table_id) → service_tables; (generated_by) → users; (organization_id, establishment_id) → establishments
- **`customer_sessions`** — `id` uuid, `organization_id` uuid, `establishment_id` uuid, `table_id` uuid, `qr_token_id` uuid, `table_session_id`? uuid, `public_session_token_hash` character, `is_test` boolean, `status` varchar, `expires_at` timestamptz, `last_seen_at`? timestamptz, `ended_at`? timestamptz, `end_reason`? varchar, `created_at`? timestamptz, `updated_at`? timestamptz
  - clés étrangères : (establishment_id, qr_token_id) → table_qr_tokens; (establishment_id, table_id) → service_tables; (establishment_id, table_session_id) → table_sessions; (organization_id, establishment_id) → establishments
- **`service_requests`** — `id` uuid, `organization_id` uuid, `establishment_id` uuid, `table_id` uuid, `table_session_id`? uuid, `customer_session_id`? uuid, `type` varchar, `note`? varchar, `status` varchar, `acknowledged_by`? uuid, `acknowledged_at`? timestamptz, `resolved_by`? uuid, `resolved_at`? timestamptz, `created_at`? timestamptz, `updated_at`? timestamptz
  - clés étrangères : (acknowledged_by) → users; (establishment_id, customer_session_id) → customer_sessions; (establishment_id, table_id) → service_tables; (establishment_id, table_session_id) → table_sessions; (organization_id, establishment_id) → establishments; (resolved_by) → users

### Catalogue et taxes (Catalog, PricingTaxes)

- **`categories`** — `id` uuid, `organization_id` uuid, `establishment_id` uuid, `parent_id`? uuid, `name` jsonb, `description`? jsonb, `image_path`? varchar, `image_status` varchar, `sort_order` integer, `status` varchar, `created_at`? timestamptz, `updated_at`? timestamptz
  - clés étrangères : (establishment_id, parent_id) → categories; (organization_id, establishment_id) → establishments
- **`products`** — `id` uuid, `organization_id` uuid, `establishment_id` uuid, `category_id` uuid, `name` jsonb, `description`? jsonb, `image_path`? varchar, `image_status` varchar, `sku`? varchar, `base_price` bigint, `currency` character, `availability_status` varchar, `preparation_time_minutes`? smallint, `preparation_station_id`? uuid, `tax_rule_id`? uuid, `sort_order` integer, `max_quantity_per_order`? smallint, `allergens` jsonb, `tags` jsonb, `created_at`? timestamptz, `updated_at`? timestamptz
  - clés étrangères : (establishment_id, category_id) → categories; (establishment_id, preparation_station_id) → preparation_stations; (establishment_id, tax_rule_id) → tax_rules; (organization_id, establishment_id) → establishments
- **`product_option_groups`** — `id` uuid, `establishment_id` uuid, `product_id` uuid, `name` jsonb, `selection_type` varchar, `is_required` boolean, `min_selections` smallint, `max_selections` smallint, `sort_order` integer, `created_at`? timestamptz, `updated_at`? timestamptz
  - clés étrangères : (establishment_id, product_id) → products
- **`product_options`** — `id` uuid, `establishment_id` uuid, `option_group_id` uuid, `name` jsonb, `price_delta` bigint, `availability_status` varchar, `sort_order` integer, `created_at`? timestamptz, `updated_at`? timestamptz
  - clés étrangères : (establishment_id, option_group_id) → product_option_groups
- **`product_availability_windows`** — `id` uuid, `establishment_id` uuid, `product_id` uuid, `weekday` smallint, `starts_at` time without time zone, `ends_at` time without time zone
  - clés étrangères : (establishment_id, product_id) → products
- **`product_area_restrictions`** — `establishment_id` uuid, `product_id` uuid, `area_id` uuid
  - clés étrangères : (establishment_id, area_id) → areas; (establishment_id, product_id) → products
- **`preparation_stations`** — `id` uuid, `organization_id` uuid, `establishment_id` uuid, `name` varchar, `station_type` varchar, `is_default` boolean, `status` varchar, `sort_order` integer, `created_at`? timestamptz, `updated_at`? timestamptz
  - clés étrangères : (organization_id, establishment_id) → establishments
- **`catalog_versions`** — `establishment_id` uuid, `organization_id` uuid, `version` bigint, `updated_at` timestamptz
  - clés étrangères : (establishment_id, organization_id) → establishments
- **`tax_rules`** — `id` uuid, `organization_id` uuid, `establishment_id` uuid, `name` varchar, `rate_basis_points` integer, `is_default` boolean, `status` varchar, `created_at`? timestamptz, `updated_at`? timestamptz
  - clés étrangères : (organization_id, establishment_id) → establishments

### Commandes et préparation (Ordering, KitchenBar)

- **`orders`** — `id` uuid, `organization_id` uuid, `establishment_id` uuid, `table_session_id` uuid, `table_id` uuid, `customer_session_id`? uuid, `order_number` integer, `business_date` date, `public_tracking_token_hash` character, `tracking_token_encrypted` text, `idempotency_key` uuid, `request_fingerprint` character, `source` varchar, `status` varchar, `priority` smallint, `subtotal` bigint, `discount_total` bigint, `tax_total` bigint, `fees_total` bigint, `total` bigint, `currency` character, `prices_include_tax` boolean, `customer_name`? varchar, `customer_phone`? varchar, `customer_note`? varchar, `catalog_version` bigint, `version` integer, `is_test` boolean, `submitted_at` timestamptz, `accepted_at`? timestamptz, `ready_at`? timestamptz, `delivered_at`? timestamptz, `completed_at`? timestamptz, `cancelled_at`? timestamptz, `created_at`? timestamptz, `updated_at`? timestamptz, `late_warned_at`? timestamptz, `late_alerted_at`? timestamptz
  - clés étrangères : (establishment_id, customer_session_id) → customer_sessions; (establishment_id, table_id) → service_tables; (establishment_id, table_session_id) → table_sessions; (organization_id, establishment_id) → establishments
- **`order_items`** — `id` uuid, `establishment_id` uuid, `order_id` uuid, `product_id`? uuid, `product_name_snapshot` jsonb, `quantity` integer, `unit_price_snapshot` bigint, `options_snapshot` jsonb, `note`? varchar, `line_total` bigint, `tax_rate_basis_points` integer, `line_tax` bigint, `preparation_station_id`? uuid, `status` varchar, `delivered_at`? timestamptz, `cancelled_reason`? varchar, `sort_order` integer, `created_at`? timestamptz, `updated_at`? timestamptz, `preparation_ticket_id`? uuid, `started_at`? timestamptz, `ready_at`? timestamptz
  - clés étrangères : (establishment_id, order_id) → orders; (establishment_id, preparation_station_id) → preparation_stations; (establishment_id, preparation_ticket_id) → preparation_tickets; (establishment_id, product_id) → products
- **`order_status_history`** — `id` uuid, `establishment_id` uuid, `order_id` uuid, `from_status`? varchar, `to_status` varchar, `actor_type` varchar, `changed_by`? uuid, `reason`? varchar, `created_at` timestamptz, `kind` varchar, `details`? jsonb
  - clés étrangères : (changed_by) → users; (establishment_id, order_id) → orders
- **`order_number_counters`** — `establishment_id` uuid, `business_date` date, `last_value` integer
  - clés étrangères : (establishment_id) → establishments
- **`preparation_tickets`** — `id` uuid, `organization_id` uuid, `establishment_id` uuid, `order_id` uuid, `preparation_station_id`? uuid, `station_name_snapshot` varchar, `status` varchar, `started_at`? timestamptz, `ready_at`? timestamptz, `cancelled_at`? timestamptz, `created_at`? timestamptz, `updated_at`? timestamptz
  - clés étrangères : (establishment_id, order_id) → orders; (establishment_id, preparation_station_id) → preparation_stations; (organization_id, establishment_id) → establishments
- **`station_assignments`** — `id` uuid, `organization_id` uuid, `establishment_id` uuid, `preparation_station_id` uuid, `user_id` uuid, `assigned_by`? uuid, `created_at` timestamptz
  - clés étrangères : (assigned_by) → users; (establishment_id, preparation_station_id) → preparation_stations; (organization_id, establishment_id) → establishments; (user_id) → users
- **`delivery_assignments`** — `id` uuid, `organization_id` uuid, `establishment_id` uuid, `order_id` uuid, `assigned_user_id`? uuid, `assigned_by`? uuid, `status` varchar, `assigned_at` timestamptz, `picked_up_at`? timestamptz, `delivered_at`? timestamptz, `released_at`? timestamptz, `created_at`? timestamptz, `updated_at`? timestamptz
  - clés étrangères : (assigned_by) → users; (assigned_user_id) → users; (establishment_id, order_id) → orders; (organization_id, establishment_id) → establishments
- **`order_issues`** — `id` uuid, `organization_id` uuid, `establishment_id` uuid, `order_id` uuid, `order_item_id`? uuid, `kind` varchar, `note`? varchar, `status` varchar, `reported_by`? uuid, `resolved_by`? uuid, `resolution_note`? varchar, `resolved_at`? timestamptz, `created_at`? timestamptz, `updated_at`? timestamptz
  - clés étrangères : (establishment_id, order_id) → orders; (establishment_id, order_item_id) → order_items; (organization_id, establishment_id) → establishments; (reported_by) → users; (resolved_by) → users
- **`sync_events`** — `id` uuid, `organization_id` uuid, `establishment_id` uuid, `origin_node_id` uuid, `aggregate_type` varchar, `aggregate_id` uuid, `event_type` varchar, `payload` jsonb, `occurred_at` timestamptz, `received_at`? timestamptz, `sync_status` varchar, `idempotency_key` varchar
  - clés étrangères : (organization_id, establishment_id) → establishments

### Finance (Billing, CashRegister)

- **`invoices`** — `id` uuid, `organization_id` uuid, `establishment_id` uuid, `table_session_id`? uuid, `mode` varchar, `invoice_number` varchar, `status` varchar, `currency` character, `subtotal` bigint, `tax_total` bigint, `discount_total` bigint, `total` bigint, `issued_by`? uuid, `issued_at` timestamptz, `closed_at`? timestamptz, `balance_left_reason`? varchar, `version` integer, `created_at`? timestamptz, `updated_at`? timestamptz
  - clés étrangères : (establishment_id, table_session_id) → table_sessions; (issued_by) → users; (organization_id, establishment_id) → establishments
- **`invoice_orders`** — `establishment_id` uuid, `invoice_id` uuid, `order_id` uuid, `attached_at` timestamptz
  - clés étrangères : (establishment_id, invoice_id) → invoices; (establishment_id, order_id) → orders
- **`invoice_number_counters`** — `establishment_id` uuid, `year` smallint, `last_value` integer
  - clés étrangères : (establishment_id) → establishments
- **`payments`** — `id` uuid, `organization_id` uuid, `establishment_id` uuid, `invoice_id` uuid, `cash_session_id`? uuid, `amount` bigint, `tip_amount` bigint, `currency` character, `method` varchar, `status` varchar, `reference`? varchar, `payer_label`? varchar, `provider`? varchar, `provider_reference`? varchar, `received_by`? uuid, `paid_at` timestamptz, `idempotency_key` uuid, `request_fingerprint` character, `voided_by`? uuid, `voided_at`? timestamptz, `void_reason`? varchar, `created_at`? timestamptz, `updated_at`? timestamptz
  - clés étrangères : (establishment_id, cash_session_id) → cash_sessions; (establishment_id, invoice_id) → invoices; (organization_id, establishment_id) → establishments; (received_by) → users; (voided_by) → users
- **`refunds`** — `id` uuid, `organization_id` uuid, `establishment_id` uuid, `payment_id` uuid, `invoice_id` uuid, `cash_session_id`? uuid, `amount` bigint, `currency` character, `method` varchar, `reason` varchar, `created_by`? uuid, `created_at` timestamptz
  - clés étrangères : (created_by) → users; (establishment_id, cash_session_id) → cash_sessions; (establishment_id, invoice_id) → invoices; (establishment_id, payment_id) → payments; (organization_id, establishment_id) → establishments
- **`cash_sessions`** — `id` uuid, `organization_id` uuid, `establishment_id` uuid, `currency` character, `opening_amount` bigint, `status` varchar, `opened_by`? uuid, `opened_at` timestamptz, `closed_by`? uuid, `closed_at`? timestamptz, `expected_amount`? bigint, `closing_amount`? bigint, `discrepancy`? bigint, `closing_note`? varchar, `created_at`? timestamptz, `updated_at`? timestamptz
  - clés étrangères : (closed_by) → users; (opened_by) → users; (organization_id, establishment_id) → establishments
- **`cash_movements`** — `id` uuid, `establishment_id` uuid, `cash_session_id` uuid, `type` varchar, `direction` varchar, `amount` bigint, `reason`? varchar, `reference_type`? varchar, `reference_id`? uuid, `created_by`? uuid, `created_at` timestamptz
  - clés étrangères : (created_by) → users; (establishment_id, cash_session_id) → cash_sessions

### Communication (Messaging)

- **`notifications`** — `id` uuid, `organization_id` uuid, `establishment_id` uuid, `recipient_user_id`? uuid, `customer_session_id`? uuid, `type` varchar, `payload` jsonb, `read_at`? timestamptz, `created_at` timestamptz
  - clés étrangères : (organization_id, establishment_id) → establishments; (recipient_user_id) → users
- **`conversations`** — `id` uuid, `organization_id` uuid, `establishment_id` uuid, `order_id` uuid, `customer_session_id`? uuid, `table_id` uuid, `status` varchar, `closed_by`? uuid, `closed_at`? timestamptz, `last_message_at`? timestamptz, `created_at`? timestamptz, `updated_at`? timestamptz
  - clés étrangères : (closed_by) → users; (establishment_id, order_id) → orders; (organization_id, establishment_id) → establishments
- **`messages`** — `id` uuid, `establishment_id` uuid, `conversation_id` uuid, `sender_type` varchar, `sender_id`? uuid, `body` varchar, `read_at`? timestamptz, `created_at` timestamptz
  - clés étrangères : (establishment_id, conversation_id) → conversations; (sender_id) → users

### Stocks (Inventory)

- **`stock_items`** — `id` uuid, `organization_id` uuid, `establishment_id` uuid, `name` varchar, `unit` varchar, `quantity_milli` bigint, `threshold_milli`? bigint, `product_id`? uuid, `status` varchar, `alerted_at`? timestamptz, `created_at`? timestamptz, `updated_at`? timestamptz
  - clés étrangères : (establishment_id, product_id) → products; (organization_id, establishment_id) → establishments
- **`stock_movements`** — `id` uuid, `establishment_id` uuid, `stock_item_id` uuid, `stock_count_id`? uuid, `type` varchar, `delta_milli` bigint, `quantity_after_milli` bigint, `reason`? varchar, `reference`? varchar, `created_by`? uuid, `created_at` timestamptz
  - clés étrangères : (created_by) → users; (establishment_id, stock_count_id) → stock_counts; (establishment_id, stock_item_id) → stock_items
- **`stock_counts`** — `id` uuid, `organization_id` uuid, `establishment_id` uuid, `note`? varchar, `counted_by`? uuid, `created_at` timestamptz
  - clés étrangères : (counted_by) → users; (organization_id, establishment_id) → establishments
- **`stock_count_lines`** — `establishment_id` uuid, `stock_count_id` uuid, `stock_item_id` uuid, `expected_milli` bigint, `counted_milli` bigint
  - clés étrangères : (establishment_id, stock_count_id) → stock_counts; (establishment_id, stock_item_id) → stock_items

### Exploitation (Operations)

- **`backup_runs`** — `id` uuid, `kind` varchar, `status` varchar, `backup_id`? varchar, `started_at` timestamptz, `finished_at`? timestamptz, `size_bytes`? bigint, `details`? jsonb, `error`? text
- **`retention_runs`** — `id` uuid, `status` varchar, `dry_run` boolean, `started_at` timestamptz, `finished_at`? timestamptz, `counts`? jsonb, `error`? text

### Infrastructure Laravel

- **`migrations`** — `id` integer, `migration` varchar, `batch` integer
- **`sessions`** — `id` varchar, `user_id`? uuid, `ip_address`? varchar, `user_agent`? text, `payload` text, `last_activity` integer
- **`cache`** — `key` varchar, `value` text, `expiration` bigint
- **`cache_locks`** — `key` varchar, `owner` varchar, `expiration` bigint
- **`jobs`** — `id` bigint, `queue` varchar, `payload` text, `attempts` smallint, `reserved_at`? integer, `available_at` integer, `created_at` integer
- **`job_batches`** — `id` varchar, `name` varchar, `total_jobs` integer, `pending_jobs` integer, `failed_jobs` integer, `failed_job_ids` text, `options`? text, `cancelled_at`? integer, `created_at` integer, `finished_at`? integer
- **`failed_jobs`** — `id` bigint, `uuid` varchar, `connection` varchar, `queue` varchar, `payload` text, `exception` text, `failed_at` timestamp without time zone
- **`password_reset_tokens`** — `email` varchar, `token` varchar, `created_at`? timestamptz
- **`personal_access_tokens`** — `id` bigint, `tokenable_type` varchar, `tokenable_id` uuid, `name` text, `token` varchar, `abilities`? text, `last_used_at`? timestamp without time zone, `expires_at`? timestamp without time zone, `created_at`? timestamp without time zone, `updated_at`? timestamp without time zone
