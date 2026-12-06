# API de hospitalización, camas y traslados — Punto 9

Base URL: `/api/v1/hospitals/{hospital}`. Todas las rutas requieren `Authorization: Bearer <token>` de Sanctum, una membresía activa en la sede indicada y el permiso `inpatient.manage`. La consulta del historial clínico relacionado requiere además `clinical.read`. Los `Form Request` validan el cuerpo y los recursos responden bajo `data`.

Las referencias de episodio, servicio, habitación, cama, internación y traslado se resuelven dentro de `{hospital}`. Un identificador existente en otra sede no autoriza el acceso ni la operación. Las operaciones que cambian estado son transaccionales y dejan auditoría.

## Solicitudes de internación

| Método y ruta | Descripción |
|---|---|
| `POST /episodes/{episode}/inpatient-requests` | Solicita una internación para un episodio abierto. |
| `GET /inpatient-requests?estado=&episodio_clinico_id=&per_page=` | Lista solicitudes; `per_page` máximo 100. |
| `GET /inpatient-requests/{inpatientRequest}` | Consulta solicitud y estado de decisión. |
| `POST /inpatient-requests/{inpatientRequest}/decision` | Acepta o rechaza; aceptar crea una estancia. |
| `POST /inpatient-requests/{inpatientRequest}/cancel` | Cancela una solicitud aún pendiente. |

Ejemplo de solicitud:

```json
{
  "servicio_solicitado_id": 12,
  "motivo": "Observación hospitalaria requerida.",
  "indicacion": "Ingresar a la unidad para observación profesional."
}
```

`evaluacion_emergencia_id` puede incluirse; debe pertenecer al mismo episodio y sede. El profesional solicitante se resuelve desde el perfil médico activo del usuario autenticado. La decisión acepta `decision: aceptado|rechazado`; el rechazo requiere `motivo_decision`. Una solicitud repetida mientras el episodio ya tiene una solicitud pendiente responde `409 inpatient_request_already_pending`.

Ejemplo resumido de respuesta:

```json
{
  "data": {
    "id": 31,
    "episodio_clinico_id": 88,
    "estado": "aceptado",
    "servicio_solicitado": { "id": 12, "nombre": "Medicina Interna" },
    "hospitalizacion": { "id": 44, "estado": "admitida" }
  }
}
```

## Habitaciones, camas y disponibilidad

| Método y ruta | Descripción |
|---|---|
| `GET /rooms` | Habitaciones de la sede con ubicación, departamento y servicio. |
| `POST /rooms` | Registra habitación en departamento de la misma sede. |
| `POST /rooms/{room}/beds` | Añade una cama a una habitación activa. |
| `GET /beds?servicio_hospitalario_id=&departamento_id=&edificio=&piso=` | Lista camas y ocupación derivada. |
| `GET /bed-availability?...` | Devuelve camas operativamente disponibles y compatibles con los filtros. |
| `PATCH /beds/{bed}/status` | Cambia estado operativo a `disponible`, `bloqueada` o `mantenimiento`. |

El alta de una habitación requiere `departamento_id` y `codigo`; `servicio_hospitalario_id`, `edificio`, `piso`, `nombre` y `tipo` son opcionales. `tipo`: `general`, `aislamiento`, `uci`, `emergencia` u `otro`. La cama requiere `codigo`. No se puede cambiar el estado de una cama ocupada ni de una cama reservada por un traslado. `ocupada` no es un estado almacenado: se deriva de las asignaciones activas.

## Estancia, asignación, traslado y alta

| Método y ruta | Descripción |
|---|---|
| `GET /hospitalizations?estado=&servicio_hospitalario_id=&paciente_id=&per_page=` | Lista estancias operativas; máximo 100 por página. No incluye notas clínicas. |
| `GET /hospitalizations/{hospitalization}` | Consulta estado, servicio, cama, solicitud y datos operativos; no incluye notas clínicas. |
| `GET /hospitalizations/{hospitalization}/history` | Consulta la estancia e historia clínica asociada. Requiere `clinical.read` adicional. |
| `POST /hospitalizations/{hospitalization}/bed-assignments` | Asigna una cama disponible y compatible. |
| `POST /bed-assignments/{assignment}/release` | Libera asignación solo cuando la estancia ya no está activa. |
| `POST /hospitalizations/{hospitalization}/transfers` | Solicita traslado; reserva la cama destino. |
| `POST /inpatient-transfers/{transfer}/accept` | Acepta un traslado solicitado. |
| `POST /inpatient-transfers/{transfer}/complete` | Ejecuta el movimiento de cama en una transacción. |
| `POST /inpatient-transfers/{transfer}/cancel` | Cancela el traslado y libera su reserva. |
| `POST /hospitalizations/{hospitalization}/discharge` | Registra alta, cierra estancia/episodio y libera cama activa. |

Asignación:

```json
{ "cama_id": 57 }
```

Traslado:

```json
{
  "cama_destino_id": 64,
  "motivo": "Reubicación interna solicitada por el servicio."
}
```

El destino debe estar disponible, activo y ser compatible con el servicio de internación. La cama de origen permanece asignada hasta completar el traslado. Mientras haya un traslado solicitado o aceptado, el alta se rechaza; cancele o complete primero el traslado.

Alta:

```json
{
  "destino": "domicilio",
  "instrucciones": "Indicaciones de continuidad registradas por el profesional responsable."
}
```

`destino`: `domicilio`, `referencia`, `transferencia`, `defuncion` u `otro`. El alta exige un perfil médico activo; las instrucciones son texto documentado por el profesional, no recomendaciones automáticas.

Respuesta de cama:

```json
{
  "data": {
    "id": 57,
    "codigo": "CAM-0057",
    "estado": "disponible",
    "estado_operativo": "ocupada",
    "disponible": false,
    "habitacion": { "id": 9, "edificio": "Bloque A", "piso": "2" }
  }
}
```

## Estados, concurrencia y auditoría

- Solicitud: `solicitado → aceptado|rechazado|cancelado`. La aceptación crea una estancia `admitida`.
- Estancia: `admitida → alta`. No se permiten asignaciones nuevas a estancias cerradas.
- Traslado: `solicitado → aceptado → completado`; puede cancelarse desde `solicitado` o `aceptado`.
- Los índices únicos parciales PostgreSQL impiden dos asignaciones activas de una cama/estancia y solicitudes o traslados pendientes duplicados. Los bloqueos de fila serializan operaciones concurrentes; una excepción revierte la transacción completa.
- La asignación, liberación, solicitud/decisión de ingreso, creación de habitaciones/camas, traslado y alta registran acciones en `auditoria_operaciones`; lecturas de registros asistenciales generan eventos en `accesos_historial_logs`.
- Errores de negocio devuelven `409` con identificador de error, como `bed_unavailable`, `inpatient_bed_already_assigned`, `inpatient_transfer_pending` o `inpatient_stay_not_active`. Errores de validación devuelven `422`; falta de autenticación `401`; falta de permiso o membresía `403`.

## Límite del módulo

Esta API cubre internación, ubicación de camas, movimientos internos y alta hospitalaria. Reutiliza el episodio, los registros de enfermería y la HCE; no implementa hospitalización clínica avanzada, laboratorio/imágenes, farmacia/inventario ni interfaces de pantalla.
