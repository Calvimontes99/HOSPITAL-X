# Diseño relacional HIS — Punto 2

## Alcance y convenciones

El proyecto ya contiene las tablas Laravel `users`, `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` y `personal_access_tokens`. Se conservan y se amplían con migraciones nuevas; no se reemplazan ni se ejecuta `migrate:fresh`.

- PostgreSQL y convenciones Laravel: PK `id` BIGINT, nombres `snake_case`, timestamps de auditoría con zona horaria.
- Las tablas pertenecientes a una sede contienen `hospital_id`, que referencia `sedes.id`. Las claves compuestas `(id, hospital_id)` permiten validar que una FK hija y su padre pertenecen a la misma sede.
- `pacientes`, su identidad documental, `historias_clinicas` y catálogos comunes son globales a la red. Así se evita duplicar a una persona por atenderla en otra sede. Los actos asistenciales sí pertenecen a una sede.
- Las relaciones clínicas usan `RESTRICT` para evitar borrar historia por cascada. Los catálogos se desactivan en vez de eliminarse; pacientes y documentos conservan estado y trazabilidad.
- Los instantes se guardan en `timestamp with time zone` y se interpretan en UTC; fechas de nacimiento y vigencias son `date`; horarios semanales son `time`. La sede define la zona usada al presentar horarios.
- Las cantidades y valores monetarios usan `numeric`, no `float`; los importes facturados son snapshots inmutables de lo cobrado.

## Catálogo de entidades y relaciones

### Administración y autorización

| Tabla | Relaciones principales y propósito |
|---|---|
| `sedes` | Raíz de aislamiento, código único, nombre, zona horaria y estado. |
| `departamentos` | Pertenece a `sedes`; código único dentro de la sede. |
| `servicios_hospitalarios` | Pertenece a sede y departamento; unidad asistencial/administrativa. |
| `consultorios` | Pertenece a sede; departamento y servicio opcionales, ambos de la misma sede. |
| `habitaciones` | Pertenece a sede y departamento; incluye edificio, piso y servicio opcionales para ubicar la unidad de internación. |
| `camas` | Pertenece a una habitación y sede; código único por habitación. El estado operativo es disponible, reservada, bloqueada o mantenimiento; la ocupación se deriva de asignaciones activas. |
| `usuario_sedes` | Pivot `users` ↔ `sedes`, con sede principal y estado de membresía; único por usuario y sede. |
| `roles` | Roles de autorización asociados a una sede, con unicidad `(hospital_id, name, guard_name)`. |
| `permissions` | Catálogo global de permisos, único por `(name, guard_name)`. |
| `model_has_roles` | Pivot polimórfico estándar compatible con permisos por equipo/sede; FK a rol y sede. |
| `model_has_permissions` | Pivot polimórfico estándar; FK a permiso y sede. |
| `role_has_permissions` | Pivot M:N entre roles y permisos; clave primaria compuesta. |
| `personal_hospitalario` | Asignación laboral por sede, vinculable a `users` y departamento; código único por sede. |
| `medicos` | Extensión 1:1 de `personal_hospitalario`; conserva matrícula y datos profesionales. |
| `enfermeros` | Extensión 1:1 de `personal_hospitalario`; conserva matrícula y datos profesionales. |
| `especialidades` | Catálogo común, código único. |
| `medico_especialidades` | Pivot sede/médico/especialidad; permite especialidad principal y vigencias. |
| `asignaciones_consultorio` | Vincula médico y consultorio de la misma sede durante un intervalo. |
| `horarios_atencion` | Médico, especialidad, servicio y asignación de consultorio; día semanal, intervalo, vigencia y duración de turno. |

### Padrón de pacientes e historia clínica longitudinal

| Tabla | Relaciones principales y propósito |
|---|---|
| `pacientes` | Identidad global, código interno único, datos personales y estado. `user_id` opcional y único para el portal; `fusionado_en_paciente_id` conserva trazabilidad de una fusión. CI y complemento no se duplican aquí. |
| `pacientes_documentos` | Muchos documentos por paciente; tipo, país emisor, número, complemento, vigencia y verificación. Columnas generadas normalizan número y complemento en PostgreSQL. |
| `pacientes_contactos` | Teléfonos/correos múltiples por paciente, con tipo, etiqueta y verificación. |
| `pacientes_responsables` | Responsables/tutores del paciente; puede apuntar a otro paciente o registrar un responsable externo. |
| `pacientes_identificaciones_temporales` | Identificador temporal único por sede, ligado al paciente provisional, al paciente definitivo al resolverse y opcionalmente a una atención de emergencia de la misma sede. Conserva el vínculo original. |
| `pacientes_alertas` | Alertas clínicas/administrativas visibles según autorización, con sede de origen, severidad y vigencia. |
| `historias_clinicas` | Relación 1:1 con paciente, número de historia único y estado de conservación. No se crea una historia distinta por sede. |
| `antecedentes_medicos` | Antecedentes longitudinales de la historia, con tipo, descripción, fechas y sede/usuario de origen. |
| `catalogo_diagnosticos` | Catálogo versionable por sistema de codificación y código; admite jerarquía padre-hijo. |
| `alergias` | Alergias de la historia clínica, sustancia, reacción, severidad y estado de verificación. |
| `enfermedades_cronicas` | Relaciona historia clínica con diagnóstico catalogado; incluye fechas y estado. |

**Regla de identidad:** el índice único parcial de PostgreSQL cubre documentos activos por `(tipo, país emisor, número normalizado, complemento normalizado)`. La normalización conserva ceros iniciales, elimina separadores y usa mayúsculas; un complemento nulo y uno vacío equivalen. La CI boliviana requiere país emisor `BO`, número compuesto por dígitos y extensión/complemento separado. Pasaportes y otros documentos conservan su propio tipo y país emisor y aceptan identificadores alfanuméricos. Una coincidencia exacta se rechaza; si coincide el número base pero difiere el complemento, se requiere confirmación explícita de un usuario con permiso `patients.identity.review`. La aplicación y la restricción única de PostgreSQL protegen también frente a solicitudes simultáneas.

### Admisión, citas y recorrido por colas

| Tabla | Relaciones principales y propósito |
|---|---|
| `citas` | Paciente global y sede; médico/especialidad/servicio y horario; estado, usuario que registra y motivo de cancelación. |
| `episodios_clinicos` | Paciente y sede; cita opcional y única cuando existe; clave idempotente opcional por sede. Agrupa la atención presencial/urgente desde llegada hasta cierre. |
| `fichas` | Una ficha por episodio; número correlativo de la sede y fecha, con estado administrativo. Se emite al registrar la llegada. |
| `colas_atencion` | Cola configurada para servicio y sede. |
| `estados_atencion` | Catálogo de estados de cola; seeded con códigos estables y clasificación terminal. |
| `turnos` | Cada paso de una ficha por una cola; reintentos identificados, prioridad y estado FK a `estados_atencion`. |
| `turnos_llamados` | Registro de cada llamado/rellamado, turno, usuario, pantalla y consultorio opcionales; conserva hora, destino y resultado. |
| `configuraciones_turnos` | Una configuración por cola/sede: prefijo y política de numeración. La reserva de número se hace transaccionalmente. |
| `pantallas_digitales` | Dispositivo lógico por sede, código y ubicación. |
| `pantallas_servicios` | Pivot entre pantalla y colas que presenta; evita duplicar la asignación del servicio. |

**Recorrido:** padrón → cita opcional → llegada y episodio → ficha → turno de triaje → llamado en pantalla → turno de consulta → consulta. Para episodios tipo emergencia se registra además `emergencias_ingresos`, sin crear evaluaciones ni triaje. El mismo episodio puede producir turnos adicionales para laboratorio, enfermería o farmacia. `citas`, `fichas` y `turnos` no representan la misma cosa: agenda, admisión y paso por una cola, respectivamente.

**Reglas del Punto 6:** la llegada se registra exclusivamente mediante `RegistrarLlegadaService`, que genera el episodio, ficha y primer turno dentro de una transacción. La clave `Idempotency-Key` se almacena en el episodio y tiene unicidad parcial por sede; además, las citas solo pueden originar un episodio. La sede y la configuración de cola se bloquean al reservar numeración; PostgreSQL mantiene restricciones únicas por sede/fecha para fichas y por sede/cola/fecha para turnos. La fecha de ficha y turno usa la zona de la sede y los instantes se persisten en UTC.

Las citas usan horarios semanales con vigencia y duración configurados. La capacidad del horario limita citas simultáneas; los bloqueos transaccionales PostgreSQL serializan reservas por médico, consultorio y paciente, y se rechazan solapamientos fuera de la capacidad, incluido el doble agendamiento de un paciente. Reprogramaciones, cancelaciones, asistencia, inasistencia y transiciones de turnos se conservan en `auditoria_operaciones`. El endpoint de pantalla requiere Sanctum y `turns.display`, y su recurso solo contiene número de ficha/turno, estado, consultorio y hora de llamado; no devuelve identidad ni información clínica.

### Atención clínica y enfermería

| Tabla | Relaciones principales y propósito |
|---|---|
| `triajes` | Uno o más por episodio, enfermero responsable, nivel de prioridad y evaluación. |
| `registros_enfermeria` | Episodio, enfermero, hora y tipo de intervención. |
| `valoraciones_enfermeria` | Extensión estructurada 1:1 de un registro de enfermería. |
| `signos_vitales` | Observaciones medidas; FK a triaje o valoración de enfermería, nunca a ambos; valor y unidad tipados. |
| `consultas_medicas` | Episodio, médico y servicio; motivo, hallazgos, evaluación y plan clínico. |
| `diagnosticos` | Diagnóstico catalogado de un episodio, asociado opcionalmente a una consulta; principal/secundario y estado de certeza. |
| `tratamientos` | Plan/intervención asociado al episodio y opcionalmente a consulta/diagnóstico. |
| `evoluciones_medicas` | Notas cronológicas de consulta, autor, firma y referencia de enmienda; no se sobreescriben notas firmadas. |
| `planes_cuidados` | Plan de cuidados por episodio, responsable y vigencia. |
| `planes_cuidados_items` | Objetivos/intervenciones de un plan; separación necesaria para normalizar el 1:N. |
| `procedimientos_enfermeria` | Procedimiento ejecutado, registro de enfermería, responsable, hora y resultado. |
| `balance_hidrico` | Observaciones de ingesta/egreso vinculadas al registro de enfermería, cantidad y unidad. |
| `administraciones_medicamentos` | Administración clínica por enfermero, enlazada al ítem de receta y al registro de enfermería; resultado (administrado, omitido, rechazado, etc.). No es una dispensación de farmacia. |

### Emergencias e internación

| Tabla | Relaciones principales y propósito |
|---|---|
| `emergencias_ingresos` | Ingreso urgente 1:1 con episodio, modo de llegada y estado operativo. |
| `emergencias_evaluaciones` | Evaluaciones de emergencia vinculadas al ingreso y a la consulta médica que contiene el detalle clínico. |
| `ingresos_hospitalarios` | Solicitud/decisión de admisión, motivo, indicación, servicio solicitado, profesional solicitante, decisor y estado; puede asociarse a evaluación de emergencia. |
| `hospitalizaciones` | Estancia efectiva 1:1 con el ingreso aceptado; episodio, servicio, responsable de admisión, fechas y estado. |
| `asignaciones_camas` | Intervalos de ocupación de cama por hospitalización; una sola asignación activa por cama y por hospitalización. |
| `traslados_hospitalarios` | Movimiento desde una asignación de cama vigente hacia una cama destino; registra solicitud, motivo, responsables, aceptación y ejecución. Una solicitud/aceptación pendiente reserva cama destino. |
| `altas_hospitalarias` | Alta 1:1 de hospitalización, destino, instrucciones de continuidad, hora, profesional y usuario responsable. |

**Reglas del Punto 9:** la solicitud pertenece al episodio y sede existentes, y no duplica el paciente ni la historia clínica. Una restricción única parcial impide dos solicitudes `solicitado` para el mismo episodio. La estancia solo se crea al aceptar la solicitud; la aceptación de una emergencia activa el estado `admitido` del ingreso de emergencia. El alta cierra la estancia y, si el episodio sigue abierto, lo cierra sin borrar las consultas ni notas relacionadas.

Las camas disponibles se seleccionan por sede, habitación activa, servicio compatible y ausencia de asignación activa. Las asignaciones tienen índices únicos parciales por cama y estancia mientras `liberada_en IS NULL`, por lo que PostgreSQL evita ocupación simultánea incluso ante solicitudes concurrentes. El estado `ocupada` se deriva de la asignación y no se almacena; `reservada` representa una cama destino de traslado pendiente. La solicitud/aceptación de traslado tiene índices únicos parciales por cama destino y estancia; completar un traslado libera la asignación de origen y crea la de destino en la misma transacción. Cancelar un traslado libera su reserva. El alta se bloquea mientras exista un traslado pendiente, libera la cama activa y registra el alta en una sola transacción.

La migración `2026_12_05_212300_allow_reserved_inpatient_beds` elimina el `CHECK` heredado de `camas.estado`, que no conocía `reservada`; el `CHECK` añadido por la migración de flujo valida el conjunto completo de estados operativos. Las operaciones sensibles generan filas en `auditoria_operaciones` y `accesos_historial_logs`. La ruta de historial clínico de una internación exige además `clinical.read`; el listado operativo no carga ni devuelve notas clínicas.

La referencia de rutas, permisos, cuerpos y respuestas REST del Punto 9 está en [api-inpatient.md](./api-inpatient.md).

### Órdenes, laboratorio e imágenes

| Tabla | Relaciones principales y propósito |
|---|---|
| `catalogo_estudios` | Catálogo común de pruebas de laboratorio e imágenes, tipo y código único. |
| `ordenes_medicas` | Orden clínica creada desde una consulta, prioridad y estado. |
| `ordenes_medicas_items` | Una orden contiene uno o varios estudios del catálogo; esta tabla evita repetir una orden por cada prueba. |
| `ordenes_laboratorio` | Extensión 1:1 de un ítem; conserva recepción, responsable y estados del procesamiento. |
| `muestras_laboratorio` | Una o más muestras por orden, código de barras, tipo, responsables y fechas de recolección/recepción/proceso/rechazo; clave de idempotencia única por orden y sede. |
| `resultados_laboratorio` | Analitos versionados por orden, muestra y analito; valor numérico o textual, unidad, referencia, estado, autor, verificador y vínculo/motivo obligatorio de enmienda. Índices únicos protegen las versiones e idempotencia. |
| `ordenes_imagen` | Extensión 1:1 de un ítem de imagen; modalidad, región, recepción, programación, realización, responsables y UID PACS opcional reservado para futura integración. |
| `resultados_imagen` | Informes versionados por orden, hallazgos, impresión, redactor, firmante y vínculo/motivo obligatorio de enmienda; se permiten varias versiones trazables. |
| `archivos_medicos` | Metadatos de archivos del paciente/episodio con vínculos a ítem/resultados, MIME, SHA-256, tamaño y marca de cifrado; el binario cifrado reside en disco privado, no en PostgreSQL. |

Las migraciones aditivas `2026_12_05_233000_add_diagnostic_workflows_and_versions`, `233100_add_imaging_order_receipt_tracking` y `233200_add_diagnostic_processing_tracking` amplían estas entidades sin duplicar órdenes médicas ni catálogos.

### Farmacia e inventario

| Tabla | Relaciones principales y propósito |
|---|---|
| `categorias_medicamentos` | Catálogo de categorías. |
| `medicamentos` | Catálogo de principio activo/producto y categoría. |
| `presentaciones_medicamentos` | Forma, concentración y unidad de dispensación de un medicamento. |
| `lotes_medicamentos` | Lote por presentación y sede, vencimiento y referencia opcional a compra. |
| `recetas` | Consulta médica, estado de firma y fecha; una consulta puede tener varias recetas. |
| `receta_items` | Presentación, dosis, vía, frecuencia, duración y cantidad prescrita. |
| `dispensaciones` | Acto de farmacia sobre una receta; permite completar parcialmente. |
| `dispensacion_items` | Cantidad dispensada por ítem y lote; admite varios lotes por receta. |
| `movimientos_inventario` | Libro mayor inmutable por lote/sede; entradas y salidas con cantidad positiva y origen opcional FK a compra o dispensación. El saldo se deriva del ledger. |
| `proveedores` | Identidad fiscal y datos de proveedor, código fiscal normalizado único. |
| `compras` | Compra por sede y proveedor, número/estado/fechas. |
| `compra_items` | Presentación, cantidad y coste unitario; al recibir se crean lotes y movimientos. |

### Facturación, auditoría y portal

| Tabla | Relaciones principales y propósito |
|---|---|
| `convenios` | Contrato/financiador por sede y vigencia. |
| `servicios_tarifas` | Precio vigente por servicio hospitalario o estudio; exactamente uno de los dos conceptos, con moneda y vigencia. |
| `facturas` | Paciente, sede, episodio opcional, convenio opcional y emisor; número único por sede. |
| `factura_items` | Descripción y precio cobrados como snapshot, cantidad e impuestos/descuento; origen opcional en ítem médico para impedir doble facturación. |
| `pagos` | Uno o más pagos parciales por factura, método, referencia y receptor. |
| `cajas` | Caja física/lógica por sede. |
| `movimientos_caja` | Entradas/salidas enlazables a un pago, usuario y clave de idempotencia. |
| `accesos_historial_logs` | Quién accedió a paciente/recurso clínico, sede, acción, motivo, IP y hora. |
| `auditoria_operaciones` | Actor, sede, acción, referencia de entidad, cambios JSONB y correlación; append-only, sin FK polimórfica destructiva. |
| `notificaciones` | Evento/carga útil JSONB y programación. |
| `notificaciones_usuarios` | Destinatario `users`, canal, envío y lectura; el paciente del portal se resuelve por `pacientes.user_id`. |

Los reportes estadísticos se derivan de episodios, turnos, órdenes, resultados, inventario y facturas mediante consultas/vistas; no se persisten copias agregadas en tablas transaccionales.

## Relaciones cardinales críticas

- `pacientes` 1:1 `historias_clinicas`; paciente 1:N documentos, contactos, alertas, citas y episodios.
- `citas` 0..1 `episodios_clinicos`; episodio 1:0..1 ficha; ficha 1:N turnos; cola 1:N turnos; turno 1:N llamados.
- Episodio 1:N triajes, consultas y registros de enfermería. Consulta 1:N diagnósticos, tratamientos, evoluciones y órdenes; consulta 1:N recetas.
- Orden médica 1:N ítems; cada ítem es de laboratorio o imagen y tiene como máximo una extensión de su tipo. Laboratorio 1:N muestras y resultados versionados; imagen 1:N informes versionados. Archivos se vinculan al ítem y, cuando se adjuntan a un resultado autorizado, a ese resultado.
- Ingreso hospitalario 0..1 hospitalización; hospitalización 1:N asignaciones de cama y traslados; como máximo una asignación activa; hospitalización 0..1 alta.
- Receta 1:N ítems; receta 1:N dispensaciones; dispensación 1:N lotes dispensados. Los movimientos de inventario reflejan entradas/salidas y no se editan para corregirlos: se agrega un movimiento compensatorio.
- Factura 1:N ítems y pagos parciales; caja 1:N movimientos.

## Estados y transiciones

Los estados de cada flujo se restringen en la base de datos a valores permitidos. Las transiciones de negocio se validan en servicios transaccionales; `auditoria_operaciones`, `turnos_llamados` y los registros de eventos conservan la trazabilidad.

| Flujo | Transiciones válidas |
|---|---|
| Cita | `programada → confirmada → registrada → completada`; `programada/confirmada → cancelada`; `confirmada → ausente`. `registrada` requiere episodio y ficha. |
| Episodio | `abierto → completado` o `abierto → cancelado`; cerrar requiere fecha de cierre. |
| Turno | `waiting → called → in_service → completed`; `called → waiting` para rellamado; `waiting/called → cancelled/no_show`. Cada llamado es un evento separado. |
| Triaje/emergencia | Triaje `pendiente → completado/cancelado`; emergencia `registrado → triaje → en_evaluacion → admitido/alta/transferido`. |
| Laboratorio/imágenes | Laboratorio: orden `ordenada → pendiente_muestra → recolectada → en_proceso → resultada → verificada`; muestra `recolectada → recibida → procesada` o `recolectada/recibida → rechazada` con motivo. Resultado `borrador → final → verificado`; la corrección crea otra versión borrador. Imagen: `ordenada → programada/en_proceso → realizada → informada`; informe `borrador → firmado`; la corrección crea nueva versión borrador. Las órdenes pueden cancelarse conforme al estado permitido. |
| Receta | `borrador → firmada → parcialmente_dispensada → dispensada`; una receta no dispensada puede cancelarse. |
| Internación | Ingreso `solicitado → aceptado/rechazado/cancelado`; estancia `admitida → alta`; cama ocupada solo durante asignación activa. |
| Traslado interno | `solicitado → aceptado → completado` o `solicitado/aceptado → cancelado`; el destino se reserva mientras está pendiente y el origen se conserva hasta completar el movimiento. |
| Factura/compra | Factura `borrador → emitida → parcialmente_pagada/pagada → anulada` (anulación auditada); compra `borrador → ordenada → recepcion_parcial/recibida` o `cancelada`. |

## Índices y restricciones de integridad

- Índices en todas las FKs y combinaciones de acceso frecuentes `(hospital_id, estado, fecha)`, `(hospital_id, patient_id, created_at)` y `(hospital_id, doctor_id, scheduled_at)`.
- Unicidad local por sede para códigos de departamento/servicio, consultorio, habitación, cama, ficha, factura, cola y personal.
- FKs compuestas con `hospital_id` en padres e hijos operativos; impiden que una cita, cola, cama, médico o factura apunte accidentalmente a otra sede.
- Índice único parcial por documento activo usando número/complemento normalizados; un único documento primario activo por paciente y un único contacto primario por tipo.
- Una única asignación activa por cama y por hospitalización mediante índices únicos parciales sobre asignaciones con `liberada_en IS NULL`; una solicitud pendiente de ingreso por episodio y un traslado pendiente por destino/estancia.
- Un solo ingreso/hospitalización/alta cuando la relación es 1:1; una sola consulta primaria por contexto; no se permite una segunda factura del mismo ítem facturable.
- Checks para rangos de fechas, valores positivos, estados, prioridad/acuidad y exclusión mutua de campos alternativos.
- No se usa `softDeletes` para hechos clínicos ni borrado en cascada. Correcciones se registran como enmiendas/eventos auditados.

## Aplicación y verificación

Las migraciones hospitalarias se ejecutan sin reconstruir ni vaciar la base existente:

```powershell
docker compose exec app php artisan migrate --force
docker compose exec app php artisan migrate:status
```

La reversión y la reconstrucción completa se probaron en una base PostgreSQL temporal aislada; no se ejecutó `migrate:fresh` en la base de desarrollo. Las transiciones de estado y las operaciones compuestas (por ejemplo, asignación transaccional de fichas, turnos y pagos) se implementarán en servicios de aplicación, no como lógica de negocio en migraciones.

## Punto 3 — Modelos Eloquent y dominio

Los modelos residen en `backend/app/Domain/{Modulo}/Models` y declaran su tabla explícitamente, ya que las tablas del dominio usan nombres españoles que no corresponden a las convenciones plurales inglesas de Eloquent. Los modelos compartidos están en `Shared/Models`: `DomainModel` bloquea la asignación masiva por defecto; `HospitalModel` agrega `hospital()` y el scope local `forHospital($id)`; `DomainPivot` representa pivotes que Eloquent necesita instanciar.

| Módulo | Modelos Eloquent |
|---|---|
| Administration | `Sede`, `Departamento`, `ServicioHospitalario`, `Consultorio`, `Habitacion`, `Cama`, `UsuarioSede`, `Rol`, `Permiso`, `PersonalHospitalario`, `Medico`, `Enfermero`, `Especialidad`, `MedicoEspecialidad`, `AsignacionConsultorio`, `HorarioAtencion` |
| PatientRegistry | `Paciente`, `PacienteDocumento`, `PacienteContacto`, `PacienteResponsable`, `PacienteIdentificacionTemporal`, `PacienteAlerta`, `HistoriaClinica`, `AntecedenteMedico`, `CatalogoDiagnostico`, `Alergia`, `EnfermedadCronica` |
| Admissions | `Cita`, `EpisodioClinico`, `Ficha`, `ColaAtencion`, `EstadoAtencion`, `Turno`, `TurnoLlamado`, `ConfiguracionTurno`, `PantallaDigital`, `PantallaServicio` |
| Clinical | `Triaje`, `RegistroEnfermeria`, `ValoracionEnfermeria`, `SignoVital`, `ConsultaMedica`, `Diagnostico`, `Tratamiento`, `EvolucionMedica`, `PlanCuidados`, `PlanCuidadosItem`, `ProcedimientoEnfermeria`, `BalanceHidrico` |
| Emergency | `EmergenciaIngreso`, `EmergenciaEvaluacion`, `IngresoHospitalario`, `Hospitalizacion`, `AsignacionCama`, `TrasladoHospitalario`, `AltaHospitalaria` |
| Diagnostics | `CatalogoEstudio`, `OrdenMedica`, `OrdenMedicaItem`, `OrdenLaboratorio`, `MuestraLaboratorio`, `ResultadoLaboratorio`, `OrdenImagen`, `ResultadoImagen`, `ArchivoMedico` |
| Pharmacy | `CategoriaMedicamento`, `Medicamento`, `PresentacionMedicamento`, `LoteMedicamento`, `Receta`, `RecetaItem`, `Dispensacion`, `DispensacionItem`, `MovimientoInventario`, `Proveedor`, `Compra`, `CompraItem`, `AdministracionMedicamento` |
| Finance | `Convenio`, `ServicioTarifa`, `Factura`, `FacturaItem`, `Pago`, `Caja`, `MovimientoCaja` |
| Audit | `AuditoriaOperacion`, `AccesoHistorialLog`, `Notificacion`, `NotificacionUsuario` |

`User` permanece en `App\Models\User` y representa la autenticación Laravel; sus relaciones adicionales son sedes/membresías, personal hospitalario, perfil de paciente, roles y permisos por sede, y notificaciones recibidas. Los pivotes de autorización polimórficos conservan el esquema de `model_has_roles` y `model_has_permissions`; `role_has_permissions` se representa mediante `belongsToMany`, no mediante una entidad de negocio duplicada. `pantallas_servicios` se modela como pivote sin `id`.

Las relaciones Eloquent siguen las claves foráneas descritas en el catálogo de entidades. Se usan casts para fechas, booleanos, JSON y valores decimales; los estados con lista cerrada se expresan mediante enums respaldados por los valores de PostgreSQL. `estados_atencion` permanece como catálogo dinámico y no se restringe a un enum PHP. No se habilita `SoftDeletes`: las tablas no incluyen `deleted_at` y los datos clínicos, movimientos de inventario y auditoría se conservan según las restricciones del esquema. Los modelos de dominio bloquean asignación masiva y el código de negocio asigna atributos explícitamente; la serialización oculta cargas útiles, IP y snapshots clínicos/auditables sensibles donde corresponde.

Algunos atributos de relación forman parte de claves foráneas compuestas hacia una fila intermedia en lugar de una FK independiente al modelo relacionado: la hospitalización y su episodio se validan junto con el ingreso hospitalario; la evaluación de emergencia y su episodio, junto con la consulta; los ítems de dispensación y su receta, junto con la dispensación; y la presentación de un movimiento de inventario, junto con su lote. Las relaciones Eloquent sobre esos atributos reflejan el identificador que guarda la tabla; la integridad de la combinación completa sigue siendo responsabilidad de PostgreSQL.

`HospitalModel::forHospital($id)` es un scope explícito, no global. Las consultas operativas deben aplicarlo en los límites de aplicación; las claves foráneas compuestas de PostgreSQL siguen siendo la barrera de integridad para relaciones entre sedes y no se sustituyen por filtros Eloquent.

### Servicio del recorrido de admisión

`App\Domain\Admissions\Services\RegistrarLlegadaService::registrar` implementa en una única transacción la llegada presencial: valida sede, paciente, cita opcional y cola de la misma sede; crea episodio y ficha; reserva un turno en estado `waiting`; actualiza la cita a `registrada` cuando aplica; y añade el evento `registrar_llegada` a `auditoria_operaciones`. Bloquea la fila de sede al asignar el número diario de ficha y bloquea `configuraciones_turnos` al reservar el siguiente número de cola, evitando duplicados entre procesos concurrentes que utilicen este servicio. Si falla cualquier paso, la transacción revierte todo el recorrido. El tipo de episodio se expresa con `EpisodioTipo`; los estados de cita/episodio/ficha y los demás flujos cerrados se tipan en enums del módulo correspondiente.

## Punto 4 — Factories y datos de demostración

Las factories de dominio están organizadas bajo `backend/database/factories/Domain/{Modulo}/Models` y se descubren desde `DomainModel::factory()`. Incluyen datos sintéticos y relaciones de la misma sede; no reducen la protección de asignación masiva de los modelos. `UserFactory` usa una contraseña aleatoria hasheada, no una contraseña compartida conocida.

Los seeders del Punto 4 cargan catálogos de estado, una sede marcada `HX-DEMO`, estructura/colas/pantalla digital, roles y permisos por sede, usuarios de demostración, catálogos sintéticos y un recorrido conectado de paciente por admisión, triaje, consulta, diagnóstico, órdenes de laboratorio e imagen, internación, farmacia, facturación, caja y una notificación del portal. Los nombres, documentos, resultados, productos y valores monetarios usan marcadores ficticios; no representan pacientes, datos clínicos ni precios reales. Los movimientos de inventario se insertan como eventos nuevos y no se actualizan ni eliminan.

El seeder principal es repetible y está bloqueado explícitamente en producción. Para ejecutarlo en desarrollo mediante Docker Compose, configura una contraseña demo local de al menos 16 caracteres en `HOSPITAL_X_DEMO_PASSWORD` y pásala únicamente al proceso de seed:

```powershell
$secure = Read-Host "Contraseña de demostración" -AsSecureString
$env:HOSPITAL_X_DEMO_PASSWORD = [System.Net.NetworkCredential]::new("", $secure).Password
try {
    docker compose exec -e HOSPITAL_X_DEMO_PASSWORD=$env:HOSPITAL_X_DEMO_PASSWORD app php artisan db:seed
} finally {
    Remove-Item Env:HOSPITAL_X_DEMO_PASSWORD
}
```

No guardes esa contraseña en el repositorio ni uses `migrate:fresh`. Los usuarios se identifican con direcciones reservadas bajo `hospital-x.example.test`; la contraseña se establece solo desde el entorno de ejecución.

## Punto 5 — Registro, identidad y padrón único

El Punto 5 reutiliza `pacientes`, `pacientes_documentos`, `pacientes_identificaciones_temporales`, `historias_clinicas`, `auditoria_operaciones` y `accesos_historial_logs`. No duplica modelos ni reescribe las migraciones anteriores. La migración aditiva `2026_12_05_220500_link_temporary_patient_identities` agrega a la identidad temporal el FK `resuelto_a_paciente_id` y el enlace opcional `emergencia_ingreso_id`. Este último usa una FK compuesta `(emergencia_ingreso_id, hospital_id)` hacia la emergencia, con índice único parcial para que una emergencia solo tenga una identidad temporal asociada. Las columnas aceptan nulos por compatibilidad; las filas resueltas deben tener un destino, y la migración rellena ese destino para resoluciones históricas. No se eliminan ni modifican registros clínicos existentes.

### Reglas de negocio y protección de datos

- Los documentos se comparan globalmente entre sedes con tipo, país emisor, número generado/normalizado por PostgreSQL y complemento normalizado. Los números se guardan como texto: no se convierten a enteros ni pierden ceros iniciales.
- La aplicación adquiere un bloqueo transaccional de PostgreSQL por identidad normalizada antes de buscar/crear. El índice único parcial existente es la última barrera contra duplicados concurrentes.
- El alta definitiva requiere al menos un nombre o apellido y un documento válido. Los documentos nuevos comienzan sin verificar; la verificación posterior cambia el estado de identidad y registra auditoría.
- Para una CI, el número base solo admite dígitos y el complemento se captura por separado. Los pasaportes y documentos de otros países mantienen tipo y país emisor; no se impone el formato numérico de la CI a todos los identificadores.
- Si otro paciente ya posee el mismo documento completo, el alta responde `409 patient_identity_conflict`. Si solo coincide el número base y difiere el complemento, la operación requiere confirmación explícita y permiso `patients.identity.review`; la coincidencia no se resuelve automáticamente.
- La identidad temporal genera `TMP-<ULID>` y crea un paciente con estado de identidad `temporal`, aun cuando no se conozcan nombres ni fecha de nacimiento. Se puede asociar a una atención de emergencia existente, de la misma sede y vinculada al mismo paciente provisional. Esta asociación no crea episodios ni admisiones.
- Al resolver la identidad, se adjunta/verifica el documento en el expediente provisional o se vincula a un expediente definitivo existente. El registro provisional queda `fusionado` con `fusionado_en_paciente_id`; la fila temporal conserva origen y destino. No se reasignan episodios, historia clínica, documentos clínicos, facturación ni eventos: permanecen en el paciente original y accesibles por la relación de fusión.
- Las respuestas serializan solo datos de identificación necesarios y enmascaran los documentos; no cargan historia clínica ni episodios. Las lecturas se escriben en `accesos_historial_logs`; los cambios importantes se registran en la tabla inmutable `auditoria_operaciones` sin CI, complemento, IP ni agente de usuario. Los conflictos esperados no se registran como errores.
- Todos los endpoints requieren Sanctum, membresía activa en la sede de la URL y el permiso específico asignado para esa sede. El seeder de autorización agrega permisos de lectura, alta, actualización, verificación, resolución, identidad temporal, enlace de emergencia y revisión.

### Endpoints API

Todos los ejemplos usan datos ficticios. El prefijo común es `/api/v1/hospitals/{hospital}/patients` y requiere `Authorization: Bearer <token>`.

| Método y ruta | Permiso | Uso |
|---|---|---|
| `POST /` | `patients.create` | Alta definitiva con documento. Devuelve `201`; la respuesta solo contiene el documento enmascarado. |
| `GET /?term=...` o `GET /?documento[tipo_documento]=ci&documento[pais_emisor]=BO&documento[numero_documento]=...` | `patients.view` | Buscar por nombre/código/identidad y recuperar el padrón sin datos clínicos. |
| `GET /{paciente}` | `patients.view` | Recuperar un paciente por ID, siguiendo la cadena de fusiones. |
| `PATCH /{paciente}` | `patients.update` | Actualizar únicamente datos demográficos permitidos; no cambia documentos ni relaciones clínicas. |
| `POST /temporary-identifications` | `patients.identity.temporary` | Crear paciente provisional sin CI. |
| `GET /temporary-identifications/{codigo}` | `patients.view` | Consultar un provisional por su código temporal. |
| `POST /temporary-identifications/{codigo}/emergency` | `patients.identity.link_emergency` | Asociar el provisional a una atención de emergencia ya existente y de la misma sede. |
| `POST /temporary-identifications/{codigo}/resolve` | `patients.identity.resolve` | Confirmar un documento y vincular o consolidar el expediente. |
| `POST /{paciente}/documents/{documento}/verify` | `patients.identity.verify` | Marcar un documento como verificado. |

Ejemplo de alta con identificadores de demostración:

```http
POST /api/v1/hospitals/1/patients
Authorization: Bearer <token>
Content-Type: application/json

{
  "nombres": "Paciente Demo",
  "apellidos": "Apellido Sintetico",
  "documento": {
    "tipo_documento": "ci",
    "pais_emisor": "BO",
    "numero_documento": "1234567",
    "complemento": "1A"
  }
}
```

Ejemplo de identidad temporal y resolución posterior:

```http
POST /api/v1/hospitals/1/patients/temporary-identifications
Authorization: Bearer <token>
Content-Type: application/json

{ "nombres": "Persona sin identificar" }
```

La respuesta contiene un código `TMP-...`. Cuando exista una atención de emergencia asociada al paciente provisional, se puede vincular con `POST /temporary-identifications/{codigo}/emergency` y `{ "emergencia_ingreso_id": 42 }`. Al confirmar la identidad:

```http
POST /api/v1/hospitals/1/patients/temporary-identifications/{codigo}/resolve
Authorization: Bearer <token>
Content-Type: application/json

{
  "documento": {
    "tipo_documento": "ci",
    "pais_emisor": "BO",
    "numero_documento": "1234567",
    "complemento": "1A"
  }
}
```

Los valores de ejemplo son sintéticos y no deben usarse como datos reales.

### Validación del Punto 5

Las pruebas de integración `tests/Feature/PatientRegistryApiTest.php` requieren PostgreSQL y usan transacciones revertidas. Ejecutar dentro de Docker:

```powershell
docker compose exec -e DB_CONNECTION=pgsql -T app php artisan test
docker compose exec -T app php artisan migrate:status
```

Las pruebas cubren alta y búsqueda, unicidad con normalización, CI y pasaporte, actualización de campos permitidos, identidad temporal y código único, resolución y fusión, vínculo de emergencia con sede, conservación de historia clínica, auditoría/accesos, permisos, token Sanctum, entradas inválidas y bloqueo PostgreSQL concurrente. La migración anterior del proyecto permanece aplicada; el Punto 5 no implementa admisión, citas, fichas, turnos ni interfaces frontend.

## Punto 7 — Triaje, enfermería y emergencias

La migración aditiva `2026_12_05_231100_add_triage_nursing_emergency_workflows` conserva las tablas clínicas, de enfermería y de emergencias existentes. Añade únicamente la configuración versionada de triaje, claves de idempotencia, asignación de área/responsable a ingresos de emergencia y eventos inmutables de seguimiento. Los registros de emergencia anteriores reciben un evento inicial durante la migración.

| Tabla o grupo | Uso y relaciones |
|---|---|
| `protocolos_triaje` | Protocolo institucional versionado por sede, con estado de borrador, activo o retirado, signos requeridos y usuarios de creación/aprobación. Solo puede haber uno activo por sede. |
| `niveles_prioridad_triaje` | Cinco niveles configurables por protocolo. La FK compuesta garantiza que cada nivel y protocolo pertenezcan a la misma sede. |
| `triajes` | Conserva episodio, enfermero responsable, prioridad, estado e idempotencia; ahora referencia la versión del protocolo aplicada. Los cambios de prioridad mantienen justificación en auditoría. |
| `signos_vitales` | Sigue ligado exclusivamente a un triaje o a una valoración de enfermería; admite una clave idempotente por sede para escritura repetible. No se derivan diagnósticos ni umbrales de sus valores. |
| `registros_enfermeria`, `valoraciones_enfermeria`, `procedimientos_enfermeria`, `administraciones_medicamentos`, `planes_cuidados`, `planes_cuidados_items` | Reutilizan las entidades existentes para notas y valoraciones de enfermería, procedimientos, administración de medicamentos y actividades. La idempotencia se aplica a registros y actividades; las notas de enfermería no se mezclan con evoluciones médicas. |
| `emergencias_ingresos` | Añade servicio responsable y personal responsable opcionales, restringidos a la misma sede mediante FKs compuestas. Continúa 1:1 con episodio. |
| `emergencias_eventos` | Historial append-only de ingreso, estados, asignaciones, evaluaciones y traslados internos. FKs compuestas aíslan sede, ingreso, servicio y personal; un trigger de PostgreSQL bloquea actualización y borrado. |

### Reglas clínicas, estados y auditoría

- Antes de registrar triajes, cada sede debe crear y activar un protocolo institucional con niveles 1–5, etiquetas, criterios y signos requeridos. El sistema no carga protocolos, nombres de categorías, umbrales, reglas de priorización ni recomendaciones clínicas por defecto. El contenido debe ser configurado y validado por la institución y sus responsables clínicos.
- La prioridad se asigna o cambia por personal autorizado; cada cambio exige justificación y queda en `auditoria_operaciones`. No se calcula automáticamente.
- Los signos se validan por tipo, unidad y rango representable por el esquema, sin interpretación clínica. Las alertas consultan únicamente signos requeridos configurados, registros pendientes y actividades incompletas; son informativas y auditadas, no contienen recomendaciones ni resultados clínicos.
- El protocolo activo queda asociado al triaje, de modo que su versión y sus requisitos permanecen rastreables incluso cuando la sede activa una versión posterior.
- Un episodio solo puede tener un triaje en estado pendiente por sede. Triajes, signos vitales, registros de enfermería y actividades de planes aceptan `Idempotency-Key`; índices únicos parciales PostgreSQL complementan las transacciones y bloqueos para impedir duplicaciones por reintento.
- Una administración de medicamento requiere una orden/ítem de receta firmado o dispensado, correspondiente al mismo episodio y con unidad compatible. El registro de enfermería documenta la administración; no realiza dispensación ni altera inventario.
- Emergencia: `registrado → triaje → en_evaluacion → alta/transferido`. Para pasar a triaje debe existir evaluación de triaje; para iniciar evaluación debe existir evaluación médica. Las transiciones, cambios de responsable y traslados entre servicios de la misma sede se registran como eventos inmutables y en auditoría.
- El estado de emergencia `admitido`, la asignación de camas, las estancias y las altas hospitalarias no se operan en este módulo; siguen fuera del alcance del Punto 7.
- Las lecturas de información clínica y las alertas registran acceso en `accesos_historial_logs`; toda escritura relevante registra actor y cambios no sensibles en `auditoria_operaciones`. Las consultas se filtran explícitamente por sede.

La descripción de rutas, permisos, entradas y respuestas está en [API de triaje, enfermería y emergencias](./api-clinical-workflows.md). La API requiere Sanctum y permisos por sede; no se implementan pantallas ni comunicación en tiempo real.

## Punto 8 — Historia Clínica Electrónica

El Punto 8 reutiliza `historias_clinicas`, `antecedentes_medicos`, `alergias`, `episodios_clinicos`, `consultas_medicas`, `evoluciones_medicas`, `diagnosticos`, `ordenes_medicas`, `ordenes_medicas_items`, `recetas` y `receta_items`. No agrega una segunda entidad para notas, prescripciones o expediente. La migración aditiva `2026_12_05_232000_extend_medical_notes_for_soap` añade las cuatro secciones SOAP y el motivo de enmienda; preserva las notas heredadas en `contenido`. Una nota puede dejar `contenido` vacío solo cuando se guardan las cuatro secciones SOAP.

### Integridad y reglas de dominio

- `historias_clinicas` sigue siendo 1:1 con `pacientes` y global a la red. Los actos, notas, antecedentes y alergias conservan su `hospital_id` de origen. Se genera un `HC-<ULID>` al abrir el expediente por primera vez, dentro de una transacción que bloquea la fila del paciente.
- La lectura del expediente combina los episodios del paciente canónico y de sus identidades fusionadas; no se reasignan ni copian episodios, notas, antecedentes ni alergias al resolver una identidad temporal.
- Las consultas pertenecen a episodio, médico y servicio de la misma sede. Las escribe un profesional con perfil médico activo en esa sede. Sus notas SOAP registran autor y tiempo.
- Las notas comienzan en `borrador`. Solo el autor médico puede actualizar un borrador y firmarlo; una consulta no se cierra mientras queden borradores. La firma establece `firmada_en`. Una corrección crea una fila `enmienda`, enlazada a una nota firmada y con motivo obligatorio.
- Checks PostgreSQL aseguran SOAP completo o ausente, origen/motivo obligatorio en adendas y contenido suficiente. Un trigger impide `UPDATE` y `DELETE` de notas firmadas o enmiendas. La corrección no modifica el original.
- Diagnósticos requieren una entrada activa de `catalogo_diagnosticos`; no se generan códigos ni diagnósticos automáticamente. La restricción única parcial existente conserva un solo diagnóstico principal por consulta/episodio.
- Órdenes médicas y recetas vinculan consulta, episodio y médico prescriptor. Las órdenes solo aceptan estudios activos del catálogo; las recetas solo aceptan presentaciones activas e incluyen posología. La receta se emite firmada por el profesional autorizado. Esta API no procesa resultados ni administra inventario o dispensaciones.
- Las lecturas registran acceso en `accesos_historial_logs`; los cambios de expediente, consulta, nota, diagnóstico, orden y receta se registran en `auditoria_operaciones` sin guardar texto clínico en los campos de auditoría. El motivo opcional de acceso se conserva en `accesos_historial_logs.motivo`.
- Todas las rutas HCE exigen Sanctum, permiso por sede y aislamiento de episodio/consulta por `hospital_id`. Las consultas públicas de turnos no exponen estas entidades.

La API del Punto 8 se describe en [API de Historia Clínica Electrónica](./api-electronic-health-record.md). El procesamiento diagnóstico se detalla en la sección del Punto 10.

## Punto 10 — Laboratorio e imágenes médicas

Las órdenes médicas y los ítems creados desde HCE siguen siendo la fuente de las solicitudes; la recepción crea como máximo una extensión diagnóstica por ítem y sede. No se crean órdenes o catálogos paralelos.

- La recepción, las muestras, el procesamiento, el rechazo, la captura y la verificación se ejecutan en transacciones y se vinculan al episodio, paciente, sede y personal activo. Las muestras requieren clave de idempotencia y código de barras; rechazar requiere motivo y responsable. No se aceptan resultados hasta que la muestra esté procesada.
- Cada resultado de laboratorio tiene versión única por `(hospital_id, orden_laboratorio_id, muestra_id, analito, version)`. La enmienda requiere resultado verificado vigente y motivo; genera una nueva fila. La clave idempotente evita insertar dos veces el mismo resultado. Los valores/rangos no se generan ni interpretan automáticamente.
- Las órdenes de imagen registran recepción, modalidad, región anatómica, programación, realización y responsables. El UID PACS solo reserva interoperabilidad futura; no existe conexión DICOM/PACS en este alcance.
- Los informes de imagen se versionan por orden y se firman por médico habilitado. Las correcciones requieren una nueva versión con motivo. Triggers PostgreSQL rechazan cambios y borrados de resultados finalizados/verificados e informes firmados.
- Los adjuntos aceptan únicamente los tipos MIME y tamaños configurados por la API, se cifran con Laravel `Crypt`, se guardan en el disco `local` privado y se verifica su SHA-256 al descargar. Los nombres físicos son UUID; las respuestas no exponen rutas del almacenamiento ni el nombre original. Descargas exigen permiso específico y generan auditoría.
- El expediente HCE muestra únicamente la versión verificada más reciente de cada analito y el informe de imágenes firmado más reciente, además de enlaces de descarga protegidos. Resultados no verificados e informes en borrador no se incorporan al resumen. No se generan diagnósticos a partir de resultados.
- `diagnostics.laboratory.manage`, `diagnostics.laboratory.verify`, `diagnostics.imaging.manage`, `diagnostics.imaging.sign`, `diagnostics.files.manage` y `diagnostics.files.read` aíslan operaciones por función y sede; las lecturas/escrituras quedan en `accesos_historial_logs` y `auditoria_operaciones`.

La API, permisos, validaciones y ejemplos están en [API de laboratorio e imágenes](./api-diagnostics.md). Este punto no implementa DICOM/PACS, inventario/dispensación farmacéutica, facturación ni interfaces visuales.

