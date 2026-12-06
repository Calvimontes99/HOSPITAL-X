# API de triaje, enfermería y emergencias — Punto 7

Prefijo común: `/api/v1/hospitals/{hospital}`. Todas las rutas requieren un token Sanctum, membresía activa en la sede y el permiso específico indicado. Los cuerpos JSON inválidos responden `422`; una transición, configuración o regla de dominio incompatible responde `409`; un recurso de otra sede responde `404`.

## Permisos

| Permiso | Acceso |
|---|---|
| `triage.read` | Consultar protocolos, triajes e historial de prioridad. |
| `triage.manage` | Registrar, completar/cancelar triajes y cambiar prioridad con justificación. |
| `triage.protocol.manage` | Crear y activar protocolos institucionales. Se reserva a personal autorizado por la sede. |
| `clinical.read` | Consultar signos vitales y registros clínicos autorizados. |
| `nursing.read` | Consultar registros de enfermería y planes de cuidados. |
| `nursing.manage` | Registrar valoraciones, notas, procedimientos, administraciones y actividades de enfermería. |
| `emergencies.read` | Consultar ingresos, evaluaciones e historial de emergencias. |
| `emergencies.manage` | Registrar evaluaciones médicas, asignar responsables, trasladar y cambiar estados. |
| `clinical.alerts.read` | Consultar alertas informativas de datos pendientes. |

Los roles del seeder de autorización otorgan permisos por sede: administración configura protocolos; enfermería registra triaje/cuidados; los roles clínicos autorizados gestionan la evaluación de emergencia. La pertenencia a una sede no sustituye el permiso requerido.

## Triaje y protocolos

| Método y ruta | Permiso | Resultado |
|---|---|---|
| `GET /triage/protocols` | `triage.read` | Lista protocolos y niveles de la sede. |
| `POST /triage/protocols` | `triage.protocol.manage` | Crea un protocolo en borrador. |
| `POST /triage/protocols/{protocol}/activate` | `triage.protocol.manage` | Activa la versión configurada y retira la versión activa anterior. |
| `POST /episodes/{episode}/triage` | `triage.manage` | Registra triaje y signos iniciales; requiere `Idempotency-Key`. |
| `GET /episodes/{episode}/triage` | `triage.read` | Historial de triajes del episodio. |
| `GET /triage/{triage}` | `triage.read` | Consulta un triaje. |
| `GET /triage/{triage}/priority-history` | `triage.read` | Consulta los cambios auditados de prioridad. |
| `PATCH /triage/{triage}/priority` | `triage.manage` | Cambia prioridad dentro del protocolo usado; exige justificación. |
| `POST /triage/{triage}/complete` | `triage.manage` | Completa un triaje pendiente. |
| `POST /triage/{triage}/cancel` | `triage.manage` | Cancela un triaje pendiente e indica motivo. |

Un protocolo requiere `codigo`, `version`, `nombre`, `signos_requeridos` (puede ser una lista vacía), y exactamente cinco elementos `niveles` con prioridades distintas del 1 al 5, cada uno con `codigo`, `nombre` y `criterios`. El servicio no predefine etiquetas, criterios, umbrales ni prioridades clínicas. La institución debe aprobar y validar la configuración antes de activarla.

Ejemplo mínimo de configuración (todos los textos son marcadores sintéticos y no un protocolo clínico):

```json
{
  "codigo": "PROTOCOLO-INSTITUCIONAL",
  "version": "1",
  "nombre": "Protocolo institucional",
  "signos_requeridos": ["frecuencia_cardiaca", "temperatura"],
  "niveles": [
    {"nivel_prioridad": 1, "codigo": "N1", "nombre": "Etiqueta validada 1", "criterios": "Criterio institucional validado"},
    {"nivel_prioridad": 2, "codigo": "N2", "nombre": "Etiqueta validada 2", "criterios": "Criterio institucional validado"},
    {"nivel_prioridad": 3, "codigo": "N3", "nombre": "Etiqueta validada 3", "criterios": "Criterio institucional validado"},
    {"nivel_prioridad": 4, "codigo": "N4", "nombre": "Etiqueta validada 4", "criterios": "Criterio institucional validado"},
    {"nivel_prioridad": 5, "codigo": "N5", "nombre": "Etiqueta validada 5", "criterios": "Criterio institucional validado"}
  ]
}
```

Ejemplo de registro de triaje. La prioridad debe existir en la versión activa, y la clave de idempotencia debe ser una UUID nueva por operación:

```http
POST /api/v1/hospitals/1/episodes/41/triage
Authorization: Bearer <token>
Idempotency-Key: 11cc7410-9937-4a2d-a004-5195e9314e8d
Content-Type: application/json

{
  "nivel_prioridad": 3,
  "motivo_consulta": "Motivo sintético de demostración",
  "evaluacion": "Observación documentada por personal autorizado",
  "signos_vitales": [
    {"tipo": "frecuencia_cardiaca", "valor": 72, "unidad": "lpm"},
    {"tipo": "temperatura", "valor": 36.5, "unidad": "C"}
  ]
}
```

Tipos de signo admitidos por el esquema: `presion_sistolica`, `presion_diastolica`, `frecuencia_cardiaca`, `frecuencia_respiratoria`, `temperatura`, `saturacion_oxigeno`, `peso`, `talla`, `glucosa` y `dolor`. Se guardan valor y unidad; no se aplican reglas médicas ni umbrales automáticos.

Cambiar prioridad:

```json
{
  "nivel_prioridad": 2,
  "justificacion": "Cambio documentado por el profesional responsable"
}
```

El historial de prioridad expone el nivel anterior/nuevo, actor y justificación. Una segunda creación de triaje pendiente para el mismo episodio responde `409 triage_pending_exists`; repetir la misma clave y carga original devuelve el registro existente, mientras que reutilizarla con datos diferentes responde `409 triage_idempotency_key_reused`.

## Signos vitales y enfermería

| Método y ruta | Permiso | Resultado |
|---|---|---|
| `GET /episodes/{episode}/vital-signs` | `clinical.read` | Lista signos asociados al episodio. |
| `POST /episodes/{episode}/vital-signs` | `nursing.manage` | Registra un signo existente de triaje o valoración de enfermería; requiere `Idempotency-Key`. |
| `GET /episodes/{episode}/nursing-records` | `nursing.read` | Lista notas y registros de enfermería. |
| `POST /episodes/{episode}/nursing-records` | `nursing.manage` | Registra valoración, intervención, observación, procedimiento o administración. Requiere `Idempotency-Key`. |
| `PATCH /nursing-records/{record}/note` | `nursing.manage` | Corrige una nota con justificación auditada. |
| `GET /episodes/{episode}/care-plans` | `nursing.read` | Consulta planes de cuidados y actividades. |
| `POST /episodes/{episode}/care-plans` | `nursing.manage` | Crea un plan de cuidados. |
| `POST /care-plans/{plan}/items` | `nursing.manage` | Añade actividad; requiere `Idempotency-Key`. |
| `POST /care-plan-items/{item}/transition` | `nursing.manage` | Marca actividad completada, omitida o cancelada; omitir/cancelar exige motivo. |
| `POST /care-plans/{plan}/close` | `nursing.manage` | Cierra el plan solo cuando no queden actividades pendientes. |

El registro `tipo: "valoracion"` requiere `valoracion` con `nivel_consciencia`, `riesgo_caida` y `movilidad`; admite `observaciones` y signos vitales. `tipo: "procedimiento"` requiere un objeto `procedimiento` con `nombre`. Las notas de enfermería se almacenan por separado de `evoluciones_medicas`.

Para registrar administración, use `tipo: "medicacion"` y un objeto `medicacion` con `receta_item_id`, `estado`, dosis, unidad y fecha/hora si el estado es `administrado`. La orden debe estar firmada o dispensada, pertenecer al mismo episodio y tener unidad compatible. Para los demás estados se exige `motivo_omision`. Este endpoint registra administración clínica; no descuenta inventario ni sustituye dispensación farmacéutica.

El endpoint independiente de signos vitales recibe `origen_tipo` (`triaje` o `valoracion_enfermeria`), `origen_id`, `tipo`, `valor` y `unidad`. El origen debe pertenecer al episodio y sede de la URL; PostgreSQL impide una relación con ambos orígenes a la vez.

## Emergencias

| Método y ruta | Permiso | Resultado |
|---|---|---|
| `GET /emergencies?estado=...&servicio_hospitalario_id=...` | `emergencies.read` | Lista ingresos de la sede, con paginación. |
| `GET /emergencies/{emergency}` | `emergencies.read` | Consulta ingreso, identidad temporal asociada, área y evaluaciones. |
| `GET /emergencies/{emergency}/history` | `emergencies.read` | Lista eventos inmutables del flujo. |
| `GET /emergencies/{emergency}/evaluations` | `emergencies.read` | Consulta evaluaciones médicas del ingreso. |
| `POST /emergencies/{emergency}/evaluations` | `emergencies.manage` | Registra evaluación (`primaria`, `secundaria` o `reevaluacion`), prioridad catalogada y hallazgos opcionales. |
| `PATCH /emergencies/{emergency}/assignment` | `emergencies.manage` | Asigna servicio y/o personal responsable activo de la misma sede. |
| `POST /emergencies/{emergency}/transfers` | `emergencies.manage` | Registra traslado interno a otro servicio activo de la misma sede con motivo. |
| `POST /emergencies/{emergency}/status` | `emergencies.manage` | Transiciona el estado con motivo requerido. |

Transiciones permitidas: `registrado → triaje → en_evaluacion → alta/transferido`. El sistema exige un triaje antes de entrar a `triaje` y una evaluación médica antes de `en_evaluacion`. La creación del triaje de un ingreso actualiza el estado de emergencia y agrega el evento correspondiente. No se habilita el estado `admitido` ni se crean hospitalizaciones, camas o estancias en este punto.

El evento de historial registra ingreso, cambio de estado, traslado, asignación y evaluación; los cambios no pueden editarse ni borrarse. Los movimientos entre servicios no equivalen a hospitalización.

## Alertas informativas

| Método y ruta | Permiso | Resultado |
|---|---|---|
| `GET /clinical/alerts?episodio_id={episode}` | `clinical.alerts.read` | Lista datos pendientes del episodio; omitir el filtro consulta los episodios abiertos pertinentes de la sede. |

Las alertas reportan exclusivamente triaje pendiente, signos configurados faltantes y actividades de enfermería pendientes. Devuelven códigos, IDs y detalles mínimos; no muestran nombres, documentos, diagnósticos ni valores clínicos y no recomiendan acciones. Cada lectura se registra en los logs de acceso y auditoría.

## Validación

Las pruebas focalizadas PostgreSQL están en `backend/tests/Feature/ClinicalWorkflowsApiTest.php`. Se ejecutan con:

```powershell
docker compose exec -T app php artisan test --filter=ClinicalWorkflowsApiTest
```
