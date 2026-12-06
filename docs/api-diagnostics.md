# API de laboratorio e imágenes — Punto 10

Base: `/api/v1/hospitals/{hospital}`. Todas las rutas requieren Sanctum y membresía activa en la sede. Las lecturas y escrituras se filtran por sede y las acciones que registran actos diagnósticos requieren personal activo asociado al usuario. Respuestas exitosas usan el sobre JSON `data`; validación incorrecta responde `422`, conflicto de estado o idempotencia `409`, y falta de permiso/membresía `403`. Los datos de los ejemplos son sintéticos.

## Permisos

| Permiso | Acceso |
|---|---|
| `diagnostics.laboratory.manage` | Consultar órdenes/muestras, recibir y procesar muestras, crear/finalizar resultados y solicitar enmiendas. |
| `diagnostics.laboratory.verify` | Verificar resultados finalizados. |
| `diagnostics.imaging.manage` | Consultar y recibir órdenes de imagen, programar/realizar estudios, crear/actualizar borradores de informes e historial. |
| `diagnostics.imaging.sign` | Firmar informes y crear enmiendas; requiere perfil médico activo. |
| `diagnostics.files.manage` | Cargar adjuntos diagnósticos permitidos. |
| `diagnostics.files.read` | Descargar adjuntos con validación de sede e integridad. |
| `clinical.read` | Consultar la HCE; los enlaces a archivos también necesitan `diagnostics.files.read`. |

Los roles `laboratorio` e `imagenologia` reciben los permisos correspondientes en el seeder de autorización. La asignación de rol no sustituye la membresía activa en la sede.

## Laboratorio

| Método | Ruta | Permiso | Descripción |
|---|---|---|---|
| `GET` | `/diagnostics/laboratory/orders` | `diagnostics.laboratory.manage` | Lista paginada; filtros opcionales `estado`, `paciente_id`, `desde`, `hasta`, `per_page` (1–100). |
| `GET` | `/diagnostics/laboratory/orders/{order}` | `diagnostics.laboratory.manage` | Orden, muestras y versiones de resultados. |
| `POST` | `/diagnostics/laboratory/order-items/{item}/receive` | `diagnostics.laboratory.manage` | Recibe el ítem de orden médica existente; no crea una orden clínica duplicada. |
| `POST` | `/diagnostics/laboratory/orders/{order}/samples` | `diagnostics.laboratory.manage` | Registra una toma de muestra con clave idempotente. |
| `POST` | `/diagnostics/laboratory/samples/{sample}/receive` | `diagnostics.laboratory.manage` | Registra recepción de muestra recolectada. |
| `POST` | `/diagnostics/laboratory/samples/{sample}/process` | `diagnostics.laboratory.manage` | Registra procesamiento y responsable; requiere muestra recibida. |
| `POST` | `/diagnostics/laboratory/samples/{sample}/reject` | `diagnostics.laboratory.manage` | Rechaza muestra con motivo y responsable. |
| `POST` | `/diagnostics/laboratory/orders/{order}/results` | `diagnostics.laboratory.manage` | Crea resultado en borrador para muestra procesada. |
| `POST` | `/diagnostics/laboratory/results/{result}/finalize` | `diagnostics.laboratory.manage` | Finaliza un borrador, sin verificarlo. |
| `POST` | `/diagnostics/laboratory/results/{result}/verify` | `diagnostics.laboratory.verify` | Verifica resultado finalizado. |
| `POST` | `/diagnostics/laboratory/results/{result}/amendments` | `diagnostics.laboratory.manage` | Crea nueva versión borrador, enlazada a la versión verificada y con motivo. |
| `GET` | `/diagnostics/laboratory/patients/{patient}/history` | `diagnostics.laboratory.manage` | Órdenes, muestras y versiones históricas de laboratorio. |

### Registrar muestra y resultado

```http
POST /api/v1/hospitals/1/diagnostics/laboratory/orders/81/samples
Authorization: Bearer <token>
Content-Type: application/json

{
  "tipo_muestra": "suero sintético",
  "idempotency_key": "sample-key-0001"
}
```

La respuesta contiene `id`, `codigo_barras`, `tipo_muestra`, estado y marcas de tiempo/responsables. Repetir clave y mismos datos devuelve la misma muestra; reutilizarla con datos distintos responde `409`.

Después de recibir y procesar la muestra se registra el resultado. Debe enviarse exactamente uno de `valor_numerico` o `valor_textual`; el backend no calcula rangos ni interpretaciones:

```json
{
  "muestra_id": 91,
  "analito": "analito de prueba",
  "valor_textual": "resultado sintético",
  "unidad": null,
  "referencia": null,
  "anormalidad": "no_aplica",
  "comentario": "Dato ficticio de validación",
  "idempotency_key": "result-key-0001"
}
```

`anormalidad` acepta `normal`, `bajo`, `alto`, `critico` o `no_aplica`; es un valor documentado por el usuario, no una interpretación automática. El resultado pasa `borrador → final → verificado`. Las correcciones requieren `analito`, uno de los valores, `anormalidad` y `motivo_enmienda`; crean una versión nueva sin cambiar la verificada. Las respuestas de orden/historial preservan las versiones y responsables.

## Imágenes

| Método | Ruta | Permiso | Descripción |
|---|---|---|---|
| `GET` | `/diagnostics/imaging/orders` | `diagnostics.imaging.manage` | Lista paginada con los mismos filtros de laboratorio. |
| `GET` | `/diagnostics/imaging/orders/{order}` | `diagnostics.imaging.manage` | Orden, estudio e informes disponibles según autorización. |
| `POST` | `/diagnostics/imaging/order-items/{item}/receive` | `diagnostics.imaging.manage` | Recibe un ítem de imagen existente; requiere `modalidad` y admite `region_anatomica`. |
| `POST` | `/diagnostics/imaging/orders/{order}/schedule` | `diagnostics.imaging.manage` | Programa la orden con `programada_en` (fecha/hora ISO-8601). |
| `POST` | `/diagnostics/imaging/orders/{order}/start` | `diagnostics.imaging.manage` | Registra inicio del estudio y profesional. |
| `POST` | `/diagnostics/imaging/orders/{order}/complete` | `diagnostics.imaging.manage` | Registra realización, fecha/hora y responsable. |
| `POST` | `/diagnostics/imaging/orders/{order}/reports` | `diagnostics.imaging.manage` | Crea informe en borrador; requiere `hallazgos` e `impresion_diagnostica`. |
| `PATCH` | `/diagnostics/imaging/reports/{report}` | `diagnostics.imaging.manage` | Actualiza solo un borrador. |
| `POST` | `/diagnostics/imaging/reports/{report}/sign` | `diagnostics.imaging.sign` | Firma informe borrador de un estudio realizado. |
| `POST` | `/diagnostics/imaging/reports/{report}/amendments` | `diagnostics.imaging.sign` | Crea nueva versión con hallazgos, impresión y `motivo_enmienda`. |
| `GET` | `/diagnostics/imaging/patients/{patient}/history` | `diagnostics.imaging.manage` | Órdenes e informes históricos. |

Los informes pasan `borrador → firmado`; un informe firmado es inmutable. La enmienda crea otra versión en borrador, que debe firmarse. `pacs_study_uid` se reserva como metadato opcional: esta API no se conecta a servidor DICOM/PACS, no transmite estudios y no simula esa integración.

## Archivos clínicos

| Método | Ruta | Permiso | Descripción |
|---|---|---|---|
| `POST` | `/diagnostic-order-items/{item}/files` | `diagnostics.files.manage` | Carga un adjunto multipart con campo `archivo`. |
| `GET` | `/diagnostic-files/{file}/download` | `diagnostics.files.read` | Descarga protegida tras validar sede, episodio y SHA-256. |

Tipos aceptados: PDF, JPEG, PNG y DICOM con los MIME configurados en servidor; máximo 20 MiB por solicitud. El contenido se cifra mediante Laravel `Crypt`, se guarda en el disco `local` privado y no se entrega desde una ruta pública. La descarga devuelve nombre interno genérico, `X-Content-Type-Options: nosniff` y `Cache-Control: private, no-store`; no expone la ruta física ni el nombre original. Cargas y descargas quedan auditadas. Los archivos ligados a un resultado solo se muestran desde HCE cuando el resultado está verificado o el informe firmado.

## Integración con HCE

`GET /patients/{patient}/clinical-record?motivo_acceso=...` mantiene el permiso `clinical.read` y devuelve en cada ítem de orden una sección `resultados_diagnosticos`. Para laboratorio incluye únicamente la versión verificada más reciente de cada analito; para imágenes, únicamente el informe firmado más reciente. Los borradores y resultados pendientes no se exponen en el resumen clínico. Los enlaces de descarga requieren además `diagnostics.files.read`. Un resultado no crea diagnósticos automáticamente.

## Auditoría y errores

Recepción, cambio de estados, toma/rechazo/proceso de muestras, creación/finalización/verificación/enmienda de resultados, programación/realización/firma y operaciones de archivos se escriben en `auditoria_operaciones`; lecturas clínicas y descargas se registran en `accesos_historial_logs`. PostgreSQL impide actualizar o eliminar resultados finalizados/verificados e informes firmados. Los recursos fuera de sede no se resuelven desde la sede solicitada.
