<?php

namespace Tests\Unit;

use App\Domain\Administration\Models\MedicoEspecialidad;
use App\Domain\Administration\Models\Sede;
use App\Domain\Admissions\Models\Cita;
use App\Domain\Admissions\Models\EpisodioClinico;
use App\Domain\Admissions\Models\Ficha;
use App\Domain\Admissions\Models\PantallaServicio;
use App\Domain\Admissions\Models\Turno;
use App\Domain\Audit\Models\AuditoriaOperacion;
use App\Domain\Clinical\Models\ConsultaMedica;
use App\Domain\Diagnostics\Models\OrdenMedica;
use App\Domain\Finance\Models\Factura;
use App\Domain\Finance\Models\Pago;
use App\Domain\PatientRegistry\Models\Paciente;
use App\Domain\Pharmacy\Models\Receta;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletes;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

class DomainModelsTest extends TestCase
{
    public function test_all_domain_model_classes_load_with_explicit_table_names(): void
    {
        $files = glob(app_path('Domain').DIRECTORY_SEPARATOR.'*'.DIRECTORY_SEPARATOR.'Models'.DIRECTORY_SEPARATOR.'*.php');

        $this->assertNotFalse($files);
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $relativePath = substr($file, strlen(app_path()) + 1, -4);
            $class = 'App\\'.str_replace(DIRECTORY_SEPARATOR, '\\', $relativePath);

            $this->assertTrue(class_exists($class), "{$class} must be autoloadable.");

            $reflection = new ReflectionClass($class);
            if ($reflection->isAbstract()) {
                continue;
            }

            $model = $reflection->newInstance();
            $this->assertInstanceOf(Model::class, $model, "{$class} must be an Eloquent model.");
            $this->assertNotSame('', $model->getTable(), "{$class} must map to a table.");
            $this->assertSame(['*'], $model->getGuarded(), "{$class} must block unreviewed mass assignment.");
            $this->assertNotContains(
                SoftDeletes::class,
                class_uses_recursive($class),
                "{$class} must not enable soft deletes without a matching deleted_at column."
            );
        }
    }

    public function test_all_declared_model_relations_can_be_constructed(): void
    {
        $files = glob(app_path('Domain').DIRECTORY_SEPARATOR.'*'.DIRECTORY_SEPARATOR.'Models'.DIRECTORY_SEPARATOR.'*.php');

        foreach ($files as $file) {
            $relativePath = substr($file, strlen(app_path()) + 1, -4);
            $class = 'App\\'.str_replace(DIRECTORY_SEPARATOR, '\\', $relativePath);
            $reflection = new ReflectionClass($class);

            if ($reflection->isAbstract()) {
                continue;
            }

            $model = $reflection->newInstance();
            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $returnType = $method->getReturnType();

                if (
                    $method->getNumberOfRequiredParameters() > 0
                    || $returnType === null
                    || ! str_starts_with((string) $returnType, 'Illuminate\\Database\\Eloquent\\Relations\\')
                ) {
                    continue;
                }

                $relation = $model->{$method->getName()}();

                $this->assertInstanceOf(
                    Relation::class,
                    $relation,
                    "{$class}::{$method->getName()} must return a valid Eloquent relation."
                );
            }
        }
    }

    #[DataProvider('relationProvider')]
    public function test_core_relations_use_expected_foreign_keys(string $modelClass, string $relationName, string $foreignKey): void
    {
        $relation = (new $modelClass)->{$relationName}();

        $this->assertInstanceOf(Relation::class, $relation);
        $this->assertSame($foreignKey, $relation->getForeignKeyName());
    }

    public static function relationProvider(): array
    {
        return [
            'patient clinical history' => [Paciente::class, 'historiaClinica', 'paciente_id'],
            'patient appointments' => [Paciente::class, 'citas', 'paciente_id'],
            'appointment episode' => [Cita::class, 'episodio', 'cita_id'],
            'episode patient' => [EpisodioClinico::class, 'paciente', 'paciente_id'],
            'episode file' => [EpisodioClinico::class, 'ficha', 'episodio_clinico_id'],
            'episode consultations' => [EpisodioClinico::class, 'consultas', 'episodio_clinico_id'],
            'file episode' => [Ficha::class, 'episodio', 'episodio_clinico_id'],
            'file queue turns' => [Ficha::class, 'turnos', 'ficha_id'],
            'turn queue' => [Turno::class, 'cola', 'cola_atencion_id'],
            'turn state' => [Turno::class, 'estadoAtencion', 'estado_atencion_id'],
            'consultation episode' => [ConsultaMedica::class, 'episodio', 'episodio_clinico_id'],
            'consultation orders' => [ConsultaMedica::class, 'ordenes', 'consulta_medica_id'],
            'medical order items' => [OrdenMedica::class, 'items', 'orden_medica_id'],
            'prescription items' => [Receta::class, 'items', 'receta_id'],
            'invoice items' => [Factura::class, 'items', 'factura_id'],
            'invoice payments' => [Factura::class, 'pagos', 'factura_id'],
            'payment invoice' => [Pago::class, 'factura', 'factura_id'],
            'site staff' => [Sede::class, 'personal', 'hospital_id'],
            'site invoices' => [Sede::class, 'facturas', 'hospital_id'],
            'doctor specialty site' => [MedicoEspecialidad::class, 'sede', 'hospital_id'],
            'screen service site' => [PantallaServicio::class, 'sede', 'hospital_id'],
            'audit actor' => [AuditoriaOperacion::class, 'actor', 'actor_user_id'],
            'user patient profile' => [User::class, 'perfilPaciente', 'user_id'],
            'user site memberships' => [User::class, 'membresiasSede', 'user_id'],
        ];
    }

    public function test_user_site_and_role_relations_keep_their_pivot_schema(): void
    {
        $siteRelation = (new User)->sedes();
        $roleRelation = (new User)->rolesHospitalarios();

        $this->assertInstanceOf(BelongsToMany::class, $siteRelation);
        $this->assertSame('usuario_sedes', $siteRelation->getTable());
        $this->assertSame('user_id', $siteRelation->getForeignPivotKeyName());
        $this->assertSame('hospital_id', $siteRelation->getRelatedPivotKeyName());

        $this->assertInstanceOf(BelongsToMany::class, $roleRelation);
        $this->assertSame('model_has_roles', $roleRelation->getTable());
        $this->assertSame('model_id', $roleRelation->getForeignPivotKeyName());
        $this->assertSame('role_id', $roleRelation->getRelatedPivotKeyName());
    }
}
