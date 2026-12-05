<?php

namespace App\Http\Requests;

use App\Services\AlmacenService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class AgendaRecoleccionRequest extends FormRequest
{
    public function rules(): array
    {
        if ($this->hasAny(['fecha_recoleccion', 'hora_recoleccion'])) {
            return [
                'fecha_recoleccion' => ['required', 'date_format:Y-m-d'],
                'hora_recoleccion' => ['required', 'date_format:H:i'],
            ];
        }

        return ['recoleccion' => ['required', 'date_format:Y-m-d\TH:i']];
    }

    protected function passedValidation(): void
    {
        if (! app(AlmacenService::class)->admiteRecoleccionEn($this->momento())) {
            throw ValidationException::withMessages([
                'recoleccion' => 'Elige un día hábil y una hora futura entre las 07:00 y las 19:00.',
            ]);
        }
    }

    public function momento(): Carbon
    {
        $datos = $this->validated();
        $fecha = $datos['recoleccion'] ?? $datos['fecha_recoleccion'].'T'.$datos['hora_recoleccion'];

        return Carbon::createFromFormat('!Y-m-d\TH:i', $fecha, AlmacenService::ZONA_RECOLECCION);
    }
}
