<?php

namespace App\Domain\Diagnostics\Services;

use App\Domain\Clinical\Exceptions\ClinicalWorkflowException;
use App\Domain\Clinical\Services\ClinicalAuditService;
use App\Domain\Diagnostics\Models\ArchivoMedico;
use App\Domain\Diagnostics\Models\OrdenImagen;
use App\Domain\Diagnostics\Models\OrdenLaboratorio;
use App\Domain\Diagnostics\Models\OrdenMedicaItem;
use App\Models\User;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class DiagnosticFileService
{
    public function __construct(
        private readonly ClinicalAuditService $audit,
        private readonly DiagnosticOrderSupport $orders,
    ) {}

    public function store(int $hospitalId, int $itemId, UploadedFile $upload, User $actor): ArchivoMedico
    {
        $storedPath = null;
        try {
            return DB::transaction(function () use ($hospitalId, $itemId, $upload, $actor, &$storedPath): ArchivoMedico {
                $personnel = $this->orders->activePersonnel($hospitalId, $actor);
                $item = OrdenMedicaItem::query()->forHospital($hospitalId)
                    ->with(['estudio', 'orden.episodio.paciente'])
                    ->whereKey($itemId)
                    ->lockForUpdate()
                    ->firstOrFail();
                if (! in_array($item->estudio->tipo, ['laboratorio', 'imagen'], true)
                    || $item->estado === 'cancelado'
                    || $item->orden->estado->value === 'cancelada') {
                    throw new ClinicalWorkflowException('diagnostic_file_order_unavailable', 'El archivo debe vincularse a una orden diagnóstica activa.');
                }

                $path = $upload->getRealPath();
                if ($path === false || ! is_file($path)) {
                    throw new ClinicalWorkflowException('diagnostic_file_unreadable', 'No se pudo leer el archivo recibido.');
                }
                $contents = file_get_contents($path);
                if ($contents === false || $contents === '') {
                    throw new ClinicalWorkflowException('diagnostic_file_unreadable', 'No se pudo leer el archivo recibido.');
                }
                $hash = hash('sha256', $contents);
                $existing = ArchivoMedico::query()->forHospital($hospitalId)->where('sha256', $hash)->first();
                if ($existing !== null) {
                    if ((int) $existing->orden_medica_item_id === (int) $item->getKey()
                        && (int) $existing->episodio_clinico_id === (int) $item->orden->episodio_clinico_id) {
                        return $existing;
                    }
                    throw new ClinicalWorkflowException('diagnostic_file_duplicate', 'El mismo archivo ya fue registrado en la sede.');
                }

                $extension = $this->extensionForMime((string) $upload->getMimeType());
                $storagePath = 'diagnostics/'.$hospitalId.'/'.Str::uuid().'.enc';
                $storedPath = $storagePath;
                $encrypted = Crypt::encryptString($contents);
                if (! Storage::disk('local')->put($storagePath, $encrypted)) {
                    throw new \RuntimeException('No se pudo guardar el archivo clínico en el almacenamiento privado.');
                }

                $imageResultId = null;
                if ($item->estudio->tipo === 'imagen') {
                    $imageOrder = OrdenImagen::query()->forHospital($hospitalId)
                        ->where('orden_medica_item_id', $itemId)
                        ->first();
                    $imageResultId = $imageOrder?->resultados()
                        ->where('estado', 'firmado')
                        ->reorder('version', 'desc')
                        ->value('id');
                }

                $laboratoryResultId = null;
                if ($item->estudio->tipo === 'laboratorio') {
                    $laboratoryOrder = OrdenLaboratorio::query()->forHospital($hospitalId)
                        ->where('orden_medica_item_id', $itemId)
                        ->first();
                    $laboratoryResultId = $laboratoryOrder?->resultados()
                        ->where('estado', 'verificado')
                        ->orderByDesc('version')
                        ->value('id');
                }

                $file = new ArchivoMedico;
                $file->forceFill([
                    'hospital_id' => $hospitalId,
                    'paciente_id' => $item->orden->episodio->paciente_id,
                    'episodio_clinico_id' => $item->orden->episodio_clinico_id,
                    'cargado_por_user_id' => $actor->getKey(),
                    'orden_medica_item_id' => $item->getKey(),
                    'resultado_laboratorio_id' => $laboratoryResultId,
                    'resultado_imagen_id' => $imageResultId,
                    'disco' => 'local',
                    'ruta' => $storagePath,
                    'nombre_original' => 'diagnostico-'.$item->getKey().'.'.$extension,
                    'mime_type' => $upload->getMimeType(),
                    'tamano_bytes' => strlen($contents),
                    'sha256' => $hash,
                    'cifrado' => true,
                    'estado' => 'activo',
                ])->save();
                $this->audit->recordOperation($hospitalId, $actor, 'diagnostic_file_uploaded', $file, null, [
                    'orden_medica_item_id' => $item->getKey(),
                    'mime_type' => $file->mime_type,
                    'tamano_bytes' => $file->tamano_bytes,
                    'sha256' => $hash,
                ]);
                $this->audit->recordPatientAccess(
                    $hospitalId,
                    $item->orden->episodio,
                    $actor,
                    ArchivoMedico::class,
                    (int) $file->getKey(),
                    'creacion',
                );

                return $file;
            });
        } catch (Throwable $exception) {
            if ($storedPath !== null) {
                Storage::disk('local')->delete($storedPath);
            }

            throw $exception;
        }
    }

    public function download(int $hospitalId, int $fileId, User $actor): Response
    {
        $file = ArchivoMedico::query()->forHospital($hospitalId)
            ->whereKey($fileId)
            ->where('estado', 'activo')
            ->with('episodio')
            ->firstOrFail();

        if ($file->episodio === null
            || (int) $file->episodio->hospital_id !== $hospitalId
            || (int) $file->episodio->paciente_id !== (int) $file->paciente_id) {
            throw new ClinicalWorkflowException('diagnostic_file_episode_mismatch', 'El archivo no está asociado a un episodio válido de esta sede.');
        }
        if ($file->disco !== 'local'
            || ! Str::startsWith($file->ruta, 'diagnostics/'.$hospitalId.'/')
            || ! $file->cifrado) {
            Log::error('Invalid diagnostic file storage metadata', [
                'hospital_id' => $hospitalId,
                'file_id' => $fileId,
            ]);
            throw new ClinicalWorkflowException('diagnostic_file_storage_invalid', 'El archivo no está disponible en almacenamiento privado.');
        }

        try {
            $encrypted = Storage::disk($file->disco)->get($file->ruta);
            $contents = Crypt::decryptString($encrypted);
        } catch (Throwable $exception) {
            Log::error('Unable to decrypt diagnostic file', [
                'hospital_id' => $hospitalId,
                'file_id' => $fileId,
                'exception' => $exception::class,
            ]);
            throw new ClinicalWorkflowException('diagnostic_file_integrity_failed', 'No fue posible verificar la integridad del archivo.');
        }

        if (! hash_equals($file->sha256, hash('sha256', $contents))) {
            Log::error('Diagnostic file hash mismatch', [
                'hospital_id' => $hospitalId,
                'file_id' => $fileId,
            ]);
            throw new ClinicalWorkflowException('diagnostic_file_integrity_failed', 'La integridad del archivo no coincide con su registro.');
        }

        $this->audit->recordPatientAccess(
            $hospitalId,
            $file->episodio,
            $actor,
            ArchivoMedico::class,
            $fileId,
            'lectura',
        );
        $this->audit->recordOperation($hospitalId, $actor, 'diagnostic_file_downloaded', $file, null, [
            'sha256' => $file->sha256,
        ]);
        $extension = $this->extensionForMime($file->mime_type);

        return response($contents, 200, [
            'Content-Type' => $file->mime_type,
            'Content-Disposition' => 'attachment; filename="diagnostic-'.$fileId.'.'.$extension.'"',
            'Content-Length' => (string) strlen($contents),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function extensionForMime(string $mime): string
    {
        return match ($mime) {
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'application/dicom' => 'dcm',
            default => throw new ClinicalWorkflowException('diagnostic_file_type_unsupported', 'El tipo de archivo no está permitido.'),
        };
    }
}
