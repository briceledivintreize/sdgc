export default {
    connection: {
        online: 'En ligne',
        degraded: 'Serveur injoignable',
        offline: 'Hors ligne',
        lastContact: 'dernier contact à {time}',
    },
    errors: {
        network: 'Le serveur est injoignable : rien n’a été enregistré. Vérifiez la connexion et réessayez.',
        unexpected: 'Une erreur inattendue est survenue. Réessayez.',
    },
    common: {
        save: 'Enregistrer',
        cancel: 'Annuler',
        loading: 'Chargement…',
        optional: 'facultatif',
        copy: 'Copier',
        copied: 'Copié',
        back: 'Retour',
        loadMore: 'Afficher plus',
        none: '—',
    },
    client: {
        qr: {
            title: 'Bienvenue',
            loading: 'Identification de votre table…',
            youAreAt: 'Vous êtes à',
            checkTable: 'Vérifiez qu’il s’agit bien de votre table avant de commander.',
            testMode: 'MODE TEST — ce QR Code sert aux essais. Aucune commande réelle ne sera transmise.',
            ordersPaused:
                'La commande en ligne n’est pas encore ouverte dans cet établissement. Adressez-vous au personnel pour commander.',
            invalid: 'Ce QR Code n’est pas ou plus valide. Adressez-vous au personnel.',
            unavailable: 'Cette table est momentanément indisponible. Adressez-vous au personnel.',
            network:
                'Impossible de joindre l’établissement. Vérifiez votre connexion (Wi-Fi ou données mobiles) puis réessayez.',
            retry: 'Réessayer',
            notAvailable:
                'La lecture des QR Codes n’est pas encore disponible. Aucune commande ne peut être passée pour le moment.',
        },
        tracking: {
            title: 'Suivi de commande',
            notAvailable: 'Le suivi des commandes n’est pas encore disponible.',
        },
    },
};
