<?php

namespace App\Http\Controllers;

use App\Actions\ExportVisits;
use App\Http\Requests\VisitFilterRequest;
use App\Http\VisitList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Descarga en Excel de los listados de visitas (RF-10): las mismas visitas de la pantalla, con los
 * filtros de fechas de la dirección (RF-09) o todas. Los permisos se declaran en las rutas (VisitPolicy).
 */
class VisitExportController extends Controller
{
    /**
     * Tipo de archivo de Excel (.xlsx), para que el navegador lo reconozca.
     */
    private const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public function mine(VisitFilterRequest $request, ExportVisits $exportVisits): BinaryFileResponse|RedirectResponse
    {
        return $this->download(VisitList::Mine, $request, $exportVisits);
    }

    public function teachers(VisitFilterRequest $request, ExportVisits $exportVisits): BinaryFileResponse|RedirectResponse
    {
        return $this->download(VisitList::Teachers, $request, $exportVisits);
    }

    /**
     * El archivo se arma en la carpeta temporal y se borra al enviarlo. Tiene datos personales: como
     * ninguna respuesta, tampoco queda en una caché (AddSecurityHeaders).
     *
     * Unas fechas que no sirven no se ignoran (se descargaría otra cosa que la pedida): se vuelve al
     * listado con esas fechas, que muestra el error.
     */
    private function download(VisitList $list, VisitFilterRequest $filter, ExportVisits $exportVisits): BinaryFileResponse|RedirectResponse
    {
        if ($filter->isWrong()) {
            return redirect()->route($list, $filter->dates());
        }

        // Se llama como el listado, y dice el período o, si son todas, el día de la descarga:
        // "mis-visitas-desde-2026-12-01.xlsx".
        $name = Str::slug($list->label());
        $range = $filter->range();
        $fileName = "{$name}-".($range->fileLabel() ?? now()->toDateString()).'.xlsx';

        $path = tempnam(sys_get_temp_dir(), "{$name}-") ?: throw new RuntimeException('No se pudo crear el archivo temporal.');

        try {
            $exportVisits->handle($list->visitsFor($filter->user()), $path, $range);
        } catch (Throwable $error) {
            File::delete($path);

            throw $error;
        }

        return response()->download($path, $fileName, ['Content-Type' => self::XLSX])->deleteFileAfterSend();
    }
}
