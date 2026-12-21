<?php

namespace App\Models\Concerns;

/** Modelos con columna `logo` (ruta relativa a public/images). */
trait ConLogo
{
    /** Logo para los PDF: dompdf no lee webp de forma fiable, así que va como PNG en base64. */
    public function logoPng(): ?string
    {
        $ruta = $this->logo ? public_path('images/'.$this->logo) : null;
        if (! $ruta || ! is_file($ruta) || ! ($image = @imagecreatefromstring(file_get_contents($ruta)))) {
            return null;
        }
        ob_start();
        imagepng($image);

        return 'data:image/png;base64,'.base64_encode(ob_get_clean());
    }
}
