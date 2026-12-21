<?php

namespace App\Support;

use App\Models\Carrito;
use App\Models\Configuracion;
use Illuminate\Http\UploadedFile;

/** Logos de la empresa y de los carritos: se guardan en public/images/empresa como WebP con transparencia. */
class Logo
{
    /** Logos versionados en el repositorio: nunca se borran. */
    private const DE_FABRICA = ['empresa/logo_tente.webp', 'empresa/logo_ricoza.webp'];

    /** Guarda el archivo reducido a 800 px y devuelve su ruta relativa. */
    public static function guardar(UploadedFile $archivo, string $prefijo): string
    {
        $image = @imagecreatefromstring(file_get_contents($archivo->getPathname()));
        abort_unless($image, 422, 'No se pudo procesar el logotipo');
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, 800 / max($width, $height));
        $output = imagecreatetruecolor(max(1, (int) ($width * $scale)), max(1, (int) ($height * $scale)));
        imagealphablending($output, false);
        imagesavealpha($output, true);
        imagecopyresampled($output, $image, 0, 0, 0, 0, imagesx($output), imagesy($output), $width, $height);
        $directory = public_path('images/empresa');
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
        $filename = "empresa/{$prefijo}_".time().'.webp';
        imagewebp($output, public_path('images/'.$filename), 88);

        return $filename;
    }

    /** Borra un logo reemplazado, salvo que sea de fábrica o lo siga usando la empresa u otro carrito. */
    public static function borrar(?string $ruta): void
    {
        if (! $ruta || in_array($ruta, self::DE_FABRICA, true)
            || Configuracion::where('logo', $ruta)->exists() || Carrito::withTrashed()->where('logo', $ruta)->exists()) {
            return;
        }
        if (is_file(public_path('images/'.$ruta))) {
            unlink(public_path('images/'.$ruta));
        }
    }
}
