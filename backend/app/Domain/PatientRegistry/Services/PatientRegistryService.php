<?php

namespace App\Domain\PatientRegistry\Services;

use App\Domain\Audit\Models\AccesoHistorialLog;
use App\Domain\Audit\Models\AuditoriaOperacion;
use App\Domain\Emergency\Models\EmergenciaIngreso;
use App\Domain\PatientRegistry\Enums\PacienteEstado;
use App\Domain\PatientRegistry\Exceptions\PatientIdentityConflictException;
use App\Domain\PatientRegistry\Exceptions\PatientRegistryPersistenceException;
use App\Domain\PatientRegistry\Models\Paciente;
use App\Domain\PatientRegistry\Models\PacienteDocumento;
use App\Domain\PatientRegistry\Models\PacienteIdentificacionTemporal;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PatientRegistryService
{
    public function __construct(
        private readonly PatientIdentityNormalizer $normalizer,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function register(int $hospitalId, array $data, User $actor): Paciente
    {
        $document = $this->normalizer->normalize($data['documento']);

        return $this->transaction('register_patient', function () use ($hospitalId, $data, $document, $actor): Paciente {
            $this->lockIdentity($document);

            if ($this->findExactDocument($document, true) !== null) {
                throw new PatientIdentityConflictException(
                    'patient_identity_conflict',
                    'Ya existe un paciente registrado con ese documento.',
                );
            }

            $baseMatchConfirmed = (bool) ($data['confirmar_coincidencia_numero_base'] ?? false);

            if ($this->hasBaseDocumentMatch($document) && ! $baseMatchConfirmed) {
                throw new PatientIdentityConflictException(
                    'identity_review_required',
                    'Existe una coincidencia del número base; revise el complemento y confirme la identidad distinta.',
                );
            }

            $patient = $this->newPatient($data, 'no_verificada');
            $this->createDocument($patient, $document);
            $this->audit($hospitalId, $actor, 'patient_registered', Paciente::class, (int) $patient->getKey(), [
                'estado_identidad' => 'no_verificada',
                'documento_registrado' => true,
                'coincidencia_numero_base_confirmada' => $baseMatchConfirmed,
            ]);

            return $this->loadPatient($patient);
        }, $document);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, Paciente>
     */
    public function search(int $hospitalId, array $filters): Collection
    {
        try {
            if (isset($filters['documento'])) {
                $document = $this->normalizer->normalize($filters['documento']);
                $exactMatch = $this->findExactDocument($document, false);

                if ($exactMatch === null && $this->hasBaseDocumentMatch($document)) {
                    throw new PatientIdentityConflictException(
                        'identity_review_required',
                        'El documento coincide parcialmente; se requiere completar o revisar el complemento.',
                    );
                }

                if ($exactMatch === null) {
                    return collect();
                }

                $patient = $this->loadPatient($this->canonicalPatient($exactMatch->paciente));

                return collect([$patient]);
            }

            $term = trim((string) ($filters['term'] ?? ''));
            if (str_starts_with(strtoupper($term), 'TMP-')) {
                $temporary = PacienteIdentificacionTemporal::query()
                    ->forHospital($hospitalId)
                    ->whereRaw('upper(codigo_temporal) = ?', [strtoupper($term)])
                    ->with('paciente')
                    ->first();

                if ($temporary !== null) {
                    return collect([$this->loadPatient($this->canonicalPatient($temporary->paciente))]);
                }
            }

            $patients = Paciente::query()
                ->whereNull('fusionado_en_paciente_id')
                ->where('estado', '!=', PacienteEstado::Fusionado->value)
                ->search($term)
                ->orderBy('apellidos')
                ->orderBy('nombres')
                ->limit(25)
                ->get();

            return $patients
                ->map(fn (Paciente $patient): Paciente => $this->loadPatient($patient));
        } catch (QueryException $exception) {
            $this->reportDatabaseFailure('search_patients', $exception);
        }
    }

    public function find(int $patientId): Paciente
    {
        $patient = Paciente::query()->whereKey($patientId)->firstOrFail();

        return $this->loadPatient($this->canonicalPatient($patient));
    }

    public function findTemporary(int $hospitalId, string $temporaryCode): PacienteIdentificacionTemporal
    {
        return PacienteIdentificacionTemporal::query()
            ->forHospital($hospitalId)
            ->where('codigo_temporal', strtoupper($temporaryCode))
            ->with(['paciente', 'resueltoA', 'ingresoEmergencia'])
            ->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(int $hospitalId, int $patientId, array $attributes, User $actor): Paciente
    {
        $attributes = $this->demographicAttributes($attributes);

        if ($attributes === []) {
            throw ValidationException::withMessages([
                'patient' => 'Indique al menos un dato permitido para actualizar.',
            ]);
        }

        return $this->transaction('update_patient', function () use ($hospitalId, $patientId, $attributes, $actor): Paciente {
            $patient = Paciente::query()->whereKey($patientId)->lockForUpdate()->firstOrFail();
            $patient = $this->canonicalPatient($patient);
            $updatedFields = array_keys($attributes);

            $patient->forceFill($attributes)->save();
            $this->audit($hospitalId, $actor, 'patient_updated', Paciente::class, (int) $patient->getKey(), [
                'campos_actualizados' => $updatedFields,
            ]);

            return $this->loadPatient($patient->refresh());
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createTemporary(int $hospitalId, array $data, User $actor): PacienteIdentificacionTemporal
    {
        return $this->transaction('create_temporary_identity', function () use ($hospitalId, $data, $actor): PacienteIdentificacionTemporal {
            $patient = $this->newPatient($data, 'temporal');
            $temporary = new PacienteIdentificacionTemporal;
            $temporary->forceFill([
                'hospital_id' => $hospitalId,
                'paciente_id' => $patient->getKey(),
                'resuelto_por_user_id' => null,
                'codigo_temporal' => 'TMP-'.Str::upper((string) Str::ulid()),
                'estado' => 'activa',
                'emitida_en' => now(),
                'resuelta_en' => null,
                'emergencia_ingreso_id' => null,
                'resuelto_a_paciente_id' => null,
            ])->save();

            $this->audit($hospitalId, $actor, 'temporary_identity_created', PacienteIdentificacionTemporal::class, (int) $temporary->getKey(), [
                'paciente_id' => $patient->getKey(),
                'estado' => 'activa',
                'emergencia_ingreso_id' => $temporary->emergencia_ingreso_id,
            ]);

            return $temporary->load(['paciente', 'ingresoEmergencia']);
        });
    }

    private function associateEmergency(
        PacienteIdentificacionTemporal $temporary,
        int $emergencyAdmissionId,
    ): PacienteIdentificacionTemporal {
        $emergency = EmergenciaIngreso::query()
            ->forHospital((int) $temporary->hospital_id)
            ->with('episodio')
            ->whereKey($emergencyAdmissionId)
            ->lockForUpdate()
            ->firstOrFail();

        if ((int) $emergency->episodio->paciente_id !== (int) $temporary->paciente_id) {
            throw new PatientIdentityConflictException(
                'emergency_patient_mismatch',
                'La atención de emergencia no corresponde al paciente provisional.',
            );
        }

        if ($temporary->emergencia_ingreso_id !== null
            && (int) $temporary->emergencia_ingreso_id !== $emergencyAdmissionId) {
            throw new PatientIdentityConflictException(
                'temporary_identity_already_linked',
                'La identidad temporal ya está asociada a otra atención de emergencia.',
            );
        }

        if ((int) $temporary->emergencia_ingreso_id === $emergencyAdmissionId) {
            return $temporary->load('ingresoEmergencia');
        }

        $temporary->forceFill(['emergencia_ingreso_id' => $emergencyAdmissionId])->save();

        return $temporary->load('ingresoEmergencia');
    }

    public function linkEmergency(
        int $hospitalId,
        string $temporaryCode,
        int $emergencyAdmissionId,
        User $actor,
    ): PacienteIdentificacionTemporal {
        return $this->transaction('link_temporary_identity_to_emergency', function () use (
            $hospitalId,
            $temporaryCode,
            $emergencyAdmissionId,
            $actor,
        ): PacienteIdentificacionTemporal {
            $temporary = PacienteIdentificacionTemporal::query()
                ->forHospital($hospitalId)
                ->where('codigo_temporal', strtoupper($temporaryCode))
                ->lockForUpdate()
                ->firstOrFail();

            if ($temporary->estado !== 'activa') {
                throw new PatientIdentityConflictException(
                    'temporary_identity_not_active',
                    'La identidad temporal ya no está activa.',
                );
            }

            $alreadyLinked = $temporary->emergencia_ingreso_id !== null;
            $temporary = $this->associateEmergency($temporary, $emergencyAdmissionId);

            if (! $alreadyLinked) {
                $this->audit($hospitalId, $actor, 'temporary_identity_linked_to_emergency', PacienteIdentificacionTemporal::class, (int) $temporary->getKey(), [
                    'emergencia_ingreso_id' => $emergencyAdmissionId,
                ]);
            }

            return $temporary->load('paciente');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{patient: Paciente, temporary: PacienteIdentificacionTemporal}
     */
    public function resolveTemporary(
        int $hospitalId,
        string $temporaryCode,
        array $data,
        User $actor,
    ): array {
        $document = $this->normalizer->normalize($data['documento']);

        return $this->transaction('resolve_temporary_identity', function () use (
            $hospitalId,
            $temporaryCode,
            $data,
            $document,
            $actor,
        ): array {
            $this->lockIdentity($document);
            $temporary = PacienteIdentificacionTemporal::query()
                ->forHospital($hospitalId)
                ->where('codigo_temporal', strtoupper($temporaryCode))
                ->lockForUpdate()
                ->firstOrFail();

            if ($temporary->estado !== 'activa') {
                throw new PatientIdentityConflictException(
                    'temporary_identity_not_active',
                    'La identidad temporal ya fue resuelta o anulada.',
                );
            }

            $provisional = Paciente::query()
                ->whereKey($temporary->paciente_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($provisional->fusionado_en_paciente_id !== null) {
                throw new PatientIdentityConflictException(
                    'identity_review_required',
                    'El paciente provisional ya está vinculado a otro expediente.',
                );
            }

            $documentRecord = $this->findExactDocument($document, true);
            $destination = $provisional;

            if ($documentRecord !== null) {
                $destination = $this->canonicalPatient($documentRecord->paciente);

                if ((int) $destination->getKey() !== (int) $provisional->getKey()
                    && $provisional->user_id !== null) {
                    throw new PatientIdentityConflictException(
                        'identity_review_required',
                        'La cuenta de portal del expediente provisional requiere revisión manual.',
                    );
                }

                $documentRecord->forceFill(['verificado_en' => now()])->save();

                if ((int) $destination->getKey() !== (int) $provisional->getKey()) {
                    $provisional->forceFill([
                        'estado' => PacienteEstado::Fusionado->value,
                        'fusionado_en_paciente_id' => $destination->getKey(),
                        'estado_identidad' => 'verificada',
                    ])->save();
                }
            } else {
                $baseMatchConfirmed = (bool) ($data['confirmar_coincidencia_numero_base'] ?? false);

                if ($this->hasBaseDocumentMatch($document) && ! $baseMatchConfirmed) {
                    throw new PatientIdentityConflictException(
                        'identity_review_required',
                        'Existe una coincidencia del número base; revise el complemento y confirme la identidad distinta.',
                    );
                }

                $documentRecord = $this->createDocument($provisional, $document);
                $documentRecord->forceFill(['verificado_en' => now()])->save();
                $provisional->forceFill($this->demographicAttributes($data) + [
                    'estado_identidad' => 'verificada',
                ])->save();
                $destination = $provisional;
            }

            if ((int) $destination->getKey() === (int) $provisional->getKey()) {
                $destination->forceFill($this->demographicAttributes($data) + [
                    'estado_identidad' => 'verificada',
                ])->save();
            } elseif ($destination->estado_identidad !== 'verificada') {
                $destination->forceFill(['estado_identidad' => 'verificada'])->save();
            }

            $temporary->forceFill([
                'estado' => 'resuelta',
                'resuelto_por_user_id' => $actor->getKey(),
                'resuelto_a_paciente_id' => $destination->getKey(),
                'resuelta_en' => now(),
            ])->save();

            $this->audit($hospitalId, $actor, 'temporary_identity_resolved', PacienteIdentificacionTemporal::class, (int) $temporary->getKey(), [
                'paciente_origen_id' => $provisional->getKey(),
                'paciente_destino_id' => $destination->getKey(),
                'estado' => 'resuelta',
                'coincidencia_numero_base_confirmada' => (bool) ($data['confirmar_coincidencia_numero_base'] ?? false),
            ]);

            if ((int) $destination->getKey() !== (int) $provisional->getKey()) {
                $this->audit($hospitalId, $actor, 'patient_identity_linked', Paciente::class, (int) $provisional->getKey(), [
                    'fusionado_en_paciente_id' => $destination->getKey(),
                    'historial_clinico_movido' => false,
                ]);
            }

            return [
                'patient' => $this->loadPatient($destination->refresh()),
                'temporary' => $temporary->load(['paciente', 'resueltoA']),
            ];
        }, $document);
    }

    public function verifyDocument(
        int $hospitalId,
        int $patientId,
        int $documentId,
        User $actor,
    ): Paciente {
        return $this->transaction('verify_patient_document', function () use ($hospitalId, $patientId, $documentId, $actor): Paciente {
            $initialDocument = PacienteDocumento::query()
                ->whereKey($documentId)
                ->where('activo', true)
                ->firstOrFail();
            $document = $this->normalizer->normalize([
                'tipo_documento' => $initialDocument->tipo_documento,
                'pais_emisor' => $initialDocument->pais_emisor,
                'numero_documento' => $initialDocument->numero_documento,
                'complemento' => $initialDocument->complemento,
            ]);
            $this->lockIdentity($document);

            $patient = Paciente::query()->whereKey($patientId)->lockForUpdate()->firstOrFail();
            $patient = $this->canonicalPatient($patient);
            $documentRecord = PacienteDocumento::query()
                ->where('paciente_id', $patient->getKey())
                ->whereKey($documentId)
                ->where('activo', true)
                ->lockForUpdate()
                ->firstOrFail();

            if ($documentRecord->verificado_en === null) {
                $documentRecord->forceFill(['verificado_en' => now()])->save();
                $patient->forceFill(['estado_identidad' => 'verificada'])->save();
                $this->audit($hospitalId, $actor, 'patient_document_verified', PacienteDocumento::class, (int) $documentRecord->getKey(), [
                    'paciente_id' => $patient->getKey(),
                    'estado_identidad' => 'verificada',
                ]);
            }

            return $this->loadPatient($patient->refresh());
        });
    }

    /**
     * @param  iterable<Paciente>  $patients
     */
    public function recordAccess(int $hospitalId, iterable $patients, User $actor): void
    {
        foreach ($patients as $patient) {
            $log = new AccesoHistorialLog;
            $log->forceFill([
                'hospital_id' => $hospitalId,
                'paciente_id' => $patient->getKey(),
                'user_id' => $actor->getKey(),
                'recurso_tipo' => Paciente::class,
                'recurso_id' => $patient->getKey(),
                'accion' => 'lectura',
                'motivo' => null,
                'ip_address' => null,
                'accedido_en' => now(),
            ])->save();
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function newPatient(array $data, string $identityState): Paciente
    {
        $patient = new Paciente;
        $patient->forceFill($this->demographicAttributes($data) + [
            'codigo_paciente' => 'PAC-'.Str::upper((string) Str::ulid()),
            'user_id' => null,
            'sexo' => $data['sexo'] ?? 'desconocido',
            'estado_identidad' => $identityState,
            'estado' => PacienteEstado::Activo->value,
            'fusionado_en_paciente_id' => null,
            'fallecido_en' => null,
        ])->save();

        return $patient;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function demographicAttributes(array $data): array
    {
        $allowed = ['nombres', 'apellidos', 'segundo_apellido', 'fecha_nacimiento', 'sexo', 'genero', 'nacionalidad'];
        $attributes = array_intersect_key($data, array_flip($allowed));

        if (isset($attributes['nacionalidad'])) {
            $attributes['nacionalidad'] = strtoupper($attributes['nacionalidad']);
        }

        return $attributes;
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function createDocument(Paciente $patient, array $document): PacienteDocumento
    {
        $hasPrimary = PacienteDocumento::query()
            ->where('paciente_id', $patient->getKey())
            ->where('activo', true)
            ->where('es_principal', true)
            ->exists();

        $record = new PacienteDocumento;
        $record->forceFill([
            'paciente_id' => $patient->getKey(),
            'tipo_documento' => $document['tipo_documento'],
            'pais_emisor' => $document['pais_emisor'],
            'numero_documento' => $document['numero_documento'],
            'complemento' => $document['complemento'],
            'es_principal' => ! $hasPrimary,
            'activo' => true,
            'verificado_en' => null,
            'vigente_hasta' => null,
        ])->save();

        return $record;
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function findExactDocument(array $document, bool $lock): ?PacienteDocumento
    {
        $query = $this->baseDocumentMatches($document)
            ->where('complemento_normalizado', $document['complemento_normalizado'])
            ->with('paciente');

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    /**
     * @param  array<string, mixed>  $document
     * @return Builder<PacienteDocumento>
     */
    private function baseDocumentMatches(array $document): Builder
    {
        return PacienteDocumento::query()
            ->where('tipo_documento', $document['tipo_documento'])
            ->where('pais_emisor', $document['pais_emisor'])
            ->where('numero_normalizado', $document['numero_normalizado'])
            ->where('activo', true);
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function hasBaseDocumentMatch(array $document): bool
    {
        return $this->baseDocumentMatches($document)->exists();
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function lockIdentity(array $document): void
    {
        $key = implode('|', [
            $document['tipo_documento'],
            $document['pais_emisor'],
            $document['numero_normalizado'],
            $document['complemento_normalizado'],
        ]);

        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$key]);
    }

    private function canonicalPatient(Paciente $patient): Paciente
    {
        $visited = [];

        while ($patient->fusionado_en_paciente_id !== null) {
            $patientId = (int) $patient->getKey();

            if (isset($visited[$patientId])) {
                throw new PatientIdentityConflictException(
                    'identity_review_required',
                    'La cadena de expedientes fusionados requiere revisión manual.',
                );
            }

            $visited[$patientId] = true;
            $patient = Paciente::query()->whereKey($patient->fusionado_en_paciente_id)->firstOrFail();
        }

        return $patient;
    }

    private function loadPatient(Paciente $patient): Paciente
    {
        return $patient->load([
            'documentos' => fn ($query) => $query->where('activo', true)->orderByDesc('es_principal'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $newState
     */
    private function audit(
        int $hospitalId,
        User $actor,
        string $action,
        string $entityType,
        int $entityId,
        array $newState,
    ): void {
        $audit = new AuditoriaOperacion;
        $audit->forceFill([
            'hospital_id' => $hospitalId,
            'actor_user_id' => $actor->getKey(),
            'accion' => $action,
            'entidad_tipo' => $entityType,
            'entidad_id' => $entityId,
            'estado_anterior' => null,
            'estado_nuevo' => $newState,
            'correlation_id' => (string) Str::uuid(),
            'ip_address' => null,
            'user_agent' => null,
            'ocurrido_en' => now(),
        ])->save();
    }

    /**
     * @template T
     *
     * @param  callable(): T  $operation
     * @param  array<string, mixed>|null  $document
     * @return T
     */
    private function transaction(
        string $operationName,
        callable $operation,
        ?array $document = null,
    ): mixed {
        try {
            return DB::transaction($operation);
        } catch (QueryException $exception) {
            $sqlState = $exception->errorInfo[0] ?? 'unknown';

            if ($sqlState === '23505' && $document !== null && $this->findExactDocument($document, false) !== null) {
                throw new PatientIdentityConflictException(
                    'patient_identity_conflict',
                    'Ya existe un paciente registrado con ese documento.',
                );
            }

            $this->reportDatabaseFailure($operationName, $exception);
        }
    }

    private function reportDatabaseFailure(string $operationName, QueryException $exception): never
    {
        Log::error('Patient registry database operation failed.', [
            'operation' => $operationName,
            'sqlstate' => $exception->errorInfo[0] ?? 'unknown',
        ]);

        throw new PatientRegistryPersistenceException(
            'No se pudo completar la operación del padrón de pacientes.',
        );
    }
}
