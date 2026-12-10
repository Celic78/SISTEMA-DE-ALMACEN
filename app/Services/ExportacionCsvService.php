<?php

namespace App\Services;

use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportacionCsvService
{
    /** @param list<string> $encabezados
     *  @param iterable<list<mixed>> $filas
     */
    public function descargar(string $archivo, array $encabezados, iterable $filas): StreamedResponse
    {
        return response()->streamDownload(function () use ($encabezados, $filas): void {
            $salida = fopen('php://output', 'wb');
            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, $encabezados, ';', '"', '');

            foreach ($filas as $fila) {
                fputcsv($salida, array_map($this->celda(...), $fila), ';', '"', '');
            }

            fclose($salida);
        }, $archivo, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function celda(mixed $valor): string|int|float
    {
        if (! is_string($valor)) {
            return $valor ?? '';
        }

        return preg_match('/^[\s]*[=+@\-]/u', $valor) ? "'{$valor}" : $valor;
    }
}
