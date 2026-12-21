<?php

namespace App\Models;

use App\Models\Concerns\ConLogo;
use Illuminate\Database\Eloquent\Model;

class Configuracion extends Model
{
    use ConLogo;

    protected $table = 'configuraciones';

    protected $fillable = ['nombre_empresa', 'eslogan', 'nit', 'direccion', 'telefono', 'logo'];
}
