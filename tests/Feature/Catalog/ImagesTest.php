<?php

declare(strict_types=1);

use App\Modules\Catalog\Services\CatalogImages;
use App\Modules\Catalog\Services\ImageResizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/*
| Images du catalogue — règles R62, R63.
*/

beforeEach(fn () => Storage::fake('local'));

/** Octets d'une image JPEG réelle, générée avec GD. */
function jpegBytes(int $width = 800, int $height = 600): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 120, 40));
    ob_start();
    imagejpeg($image, null, 90);

    return (string) ob_get_clean();
}

function jpegUpload(int $width = 800, int $height = 600, string $name = 'photo.jpg'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, jpegBytes($width, $height));
}

it('réencode l’image en WebP 1200 px et 400 px et la sert par /media (R62, R63)', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $category] = catalogBasics($establishment, $owner);
    $id = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($category))->json('data.id');

    // File « sync » en test : le traitement est immédiat.
    $this->actingAs($owner, 'sanctum')->post(establishmentApi($establishment, "/products/{$id}/image"), ['image' => jpegUpload(1600, 1200)], ['Accept' => 'application/json'])
        ->assertStatus(202);

    $product = $this->actingAs($owner, 'sanctum')->getJson(establishmentApi($establishment, "/products/{$id}"))
        ->assertJsonPath('data.image_status', 'ready')->json('data');

    $files = Storage::disk('local')->files("catalog/{$establishment->id}");
    expect($files)->toHaveCount(2);

    $large = Storage::disk('local')->get(collect($files)->first(fn ($f) => str_ends_with($f, '-1200.webp')));
    $small = Storage::disk('local')->get(collect($files)->first(fn ($f) => str_ends_with($f, '-400.webp')));
    expect(getimagesizefromstring((string) $large))->toMatchArray([0 => 1200, 1 => 900, 'mime' => 'image/webp'])
        ->and(getimagesizefromstring((string) $small)[0])->toBe(400);

    $this->get(parse_url($product['image']['small'], PHP_URL_PATH))
        ->assertOk()->assertHeader('Content-Type', 'image/webp')
        ->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');

    // Aucun fichier temporaire ne reste.
    expect(Storage::disk('local')->files('uploads/tmp'))->toBe([]);
});

it('remplace l’ancienne image et supprime ses fichiers', function (): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $category] = catalogBasics($establishment, $owner);
    $id = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($category))->json('data.id');

    $this->actingAs($owner, 'sanctum')->post(establishmentApi($establishment, "/products/{$id}/image"), ['image' => jpegUpload()], ['Accept' => 'application/json'])->assertStatus(202);
    $this->actingAs($owner, 'sanctum')->post(establishmentApi($establishment, "/products/{$id}/image"), ['image' => jpegUpload()], ['Accept' => 'application/json'])->assertStatus(202);
    expect(Storage::disk('local')->files("catalog/{$establishment->id}"))->toHaveCount(2);

    $this->actingAs($owner, 'sanctum')->deleteJson(establishmentApi($establishment, "/products/{$id}/image"))->assertOk()->assertJsonPath('data.image', null);
    expect(Storage::disk('local')->files("catalog/{$establishment->id}"))->toBe([]);
});

it('refuse un fichier qui n’est pas une image, trop lourd ou trop petit (R62)', function (UploadedFile $file): void {
    [$owner, $establishment] = ownerWithEstablishment();
    [, $category] = catalogBasics($establishment, $owner);
    $id = $this->actingAs($owner, 'sanctum')->postJson(establishmentApi($establishment, '/products'), productPayload($category))->json('data.id');

    $this->actingAs($owner, 'sanctum')->post(establishmentApi($establishment, "/products/{$id}/image"), ['image' => $file], ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonStructure(['errors' => ['image']]);
})->with([
    'pdf' => fn () => UploadedFile::fake()->create('menu.pdf', 100, 'application/pdf'),
    'trop petite' => fn () => jpegUpload(150, 150),
    'trop lourde' => fn () => UploadedFile::fake()->image('enorme.jpg', 3000, 3000)->size(6000),
]);

it('supprime les métadonnées EXIF (coordonnées GPS d’une photo de téléphone)', function (): void {
    $jpeg = jpegBytes();
    // Segment APP1 EXIF minimal contenant un marqueur reconnaissable.
    $exif = "Exif\0\0".'GPS-SECRET-48.8566N-2.3522E';
    $withExif = "\xFF\xD8\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);

    $webp = app(ImageResizer::class)->toWebp($withExif, 400);

    expect($withExif)->toContain('GPS-SECRET')
        ->and($webp)->not->toContain('GPS-SECRET')
        ->and(substr($webp, 8, 4))->toBe('WEBP');
});

it('ne sert que des fichiers du catalogue (aucun parcours de dossier)', function (): void {
    Storage::disk('local')->put('secret.txt', 'privé');

    $this->get('/media/../secret.txt')->assertNotFound();
    $this->get('/media/secret.txt')->assertNotFound();
    $this->get('/media/catalog/'.str_repeat('a', 36).'/product-x.webp')->assertNotFound();
});

it('expose l’adresse des images seulement une fois prêtes', function (): void {
    expect(CatalogImages::urls('catalog/x/product-y-zzzzzzzz', 'processing'))->toBeNull()
        ->and(CatalogImages::urls('catalog/x/product-y-zzzzzzzz', 'ready'))->toHaveKeys(['large', 'small']);
});
