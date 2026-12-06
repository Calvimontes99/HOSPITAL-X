# API de Historia Clínica Electrónica

Base: `/api/v1/hospitals/{hospital}`. Todas las rutas requieren un token Sanctum y una membresía activa en la sede. Las lecturas requieren `clinical.read`; las escrituras clínicas requieren `clinical.write` y un perfil médico activo cuando crean o firman actos médicos. Las respuestas usan el sobre `data`. Los ejemplos son ficticios.

## Expediente e historial

| Método | Ruta | Permiso | Descripción |
|---|---|---|---|
| `GET` | `/patients/{patient}/clinical-record` | `clinical.read` | Expediente, antecedentes, alergias y atenciones cronológicas de la persona y sus identidades fusionadas. |
| `POST` | `/patients/{patient}/clinical-record/antecedents` | `clinical.write` | Añade un antecedente personal, familiar, quirúrgico, obstétrico, social u otro. |
| `POST` | `/patients/{patient}/clinical-record/allergies` | `clinical.write` | Registra una alergia/reacción en estado activo. |
| `POST` | `/episodes/{episode}/consultations` | `clinical.write` | Abre consulta asociada al episodio, servicio y médico autenticado. |

`GET /patients/{patient}/clinical-record?motivo_acceso=...` acepta un motivo opcional (5–1000 caracteres), registrado en `accesos_historial_logs`. El resumen no incluye CI ni documentos de identidad. Las atenciones originadas antes de una fusión se consultan desde el expediente canónico sin reasignar registros.

Ejemplo de consulta del expediente:

```http
GET /api/v1/hospitals/1/patients/42/clinical-record?motivo_acceso=Revision%20asistencial
Authorization: Bearer <token>
```

```json
{
  "data": {
    "paciente": {
      "id": 42,
      "codigo_paciente": "PX-DEMO",
      "nombres": "Paciente Demo",
      "apellidos": "Apellido Sintetico",
      "estado_identidad": "verificada"
    },
    "historia_clinica": {
      "id": 17,
      "numero_historia": "HC-01J...",
      "estado": "activa"
    },
    "antecedentes": [],
    "alergias": [],
    "episodios": []
  }
}
```

Los antecedentes requieren `tipo` y `descripcion`; `fecha_inicio` y `fecha_fin` son opcionales y el fin no puede preceder al inicio. Las alergias requieren `sustancia`; `reaccion`, `severidad` (`leve`, `moderada`, `grave`, `desconocida`) y `observaciones` son opcionales.

## Consultas, notas SOAP y adendas

| Método | Ruta | Permiso | Descripción |
|---|---|---|---|
| `POST` | `/episodes/{episode}/consultations` | `clinical.write` | Inicia consulta; recibe servicio requerido y, opcionalmente, especialidad, tipo y motivo. |
| `GET` | `/consultations/{consultation}/notes` | `clinical.read` | Lista notas, firma y adendas en orden cronológico; registra acceso al historial. |
| `POST` | `/consultations/{consultation}/notes` | `clinical.write` | Crea borrador SOAP. |
| `PATCH` | `/clinical-notes/{note}` | `clinical.write` | Actualiza únicamente un borrador propio; requiere los cuatro campos SOAP. |
| `POST` | `/clinical-notes/{note}/sign` | `clinical.write` | Firma una nota propia en borrador. |
| `POST` | `/clinical-notes/{note}/amendments` | `clinical.write` | Agrega una corrección trazable a una nota firmada; no cambia el original. |
| `POST` | `/consultations/{consultation}/complete` | `clinical.write` | Cierra una consulta propia si no tiene notas borrador pendientes. |

El borrador requiere `soap_subjetivo`, `soap_objetivo`, `soap_evaluacion` y `soap_plan`, todos no vacíos. `contenido` puede omitirse. La firma y la creación de adendas tienen transacciones y auditoría; las restricciones PostgreSQL impiden cambiar o eliminar notas firmadas.

```http
POST /api/v1/hospitals/1/consultations/73/notes
Authorization: Bearer <token>
Content-Type: application/json

{
  "soap_subjetivo": "Relato ficticio del paciente.",
  "soap_objetivo": "Hallazgos observados por el profesional.",
  "soap_evaluacion": "Evaluación documentada por el profesional.",
  "soap_plan": "Plan registrado por el profesional."
}
```

Adenda:

```json
{
  "motivo": "Corrección de transcripción documentada.",
  "contenido": "Aclaración trazable del registro firmado."
}
```

Una adenda puede incluir las cuatro secciones SOAP completas o ninguna. Las operaciones de actualización y firma no registran el texto clínico en los campos JSON de auditoría.

## Diagnósticos, órdenes y recetas

| Método | Ruta | Permiso | Descripción |
|---|---|---|---|
| `POST` | `/consultations/{consultation}/diagnoses` | `clinical.write` | Registra diagnóstico desde un ID activo del catálogo existente. |
| `POST` | `/consultations/{consultation}/diagnostic-orders` | `clinical.write` | Emite orden de laboratorio/imágenes con uno o más estudios activos del catálogo. |
| `POST` | `/consultations/{consultation}/prescriptions` | `clinical.write` | Emite receta firmada con una o más presentaciones activas y posología. |

El diagnóstico acepta `catalogo_diagnostico_id` (requerido), `es_principal` (booleano), `certeza` (`presuntivo`, `confirmado`, `descartado` o `resuelto`) y `observaciones`. El sistema no interpreta ni genera códigos: el catálogo existente debe ser provisto y validado institucionalmente.

La orden requiere `items`, un arreglo de `{ "estudio_id": <id> }`, y acepta prioridad `rutina`, `urgente` o `stat` e indicaciones. La API solo emite la orden; no procesa muestras ni resultados.

El resumen del expediente incorpora, por cada ítem de orden, `resultados_diagnosticos`: laboratorio devuelve solo la versión verificada más reciente de cada analito; imágenes devuelve solo el informe firmado más reciente. No se incluyen borradores ni resultados pendientes, y estos datos nunca se convierten automáticamente en diagnósticos. Los enlaces de archivos requieren también `diagnostics.files.read` y vuelven a validar sede, episodio e integridad en la descarga. El flujo diagnóstico completo está documentado en [API de laboratorio e imágenes](./api-diagnostics.md).

La receta requiere `items` con `presentacion_medicamento_id`, `dosis`, `unidad_dosis`, `via_administracion`, `frecuencia` y `cantidad_prescrita`; `duracion_dias` e indicaciones son opcionales. La escritura de receta no dispensa medicamentos ni altera existencias.

Ejemplo de respuesta de nota:

```json
{
  "data": {
    "id": 91,
    "consulta_medica_id": 73,
    "autor_user_id": 8,
    "estado": "borrador",
    "soap": {
      "subjetivo": "Relato ficticio del paciente.",
      "objetivo": "Hallazgos observados por el profesional.",
      "evaluacion": "Evaluación documentada por el profesional.",
      "plan": "Plan registrado por el profesional."
    },
    "enmienda_de_id": null,
    "motivo_enmienda": null,
    "registrada_en": "2026-12-05T..."
  }
}
```

Los errores de autorización de sede son `403`; recursos fuera de sede no se resuelven como recursos locales. Las transiciones de negocio inválidas devuelven `409` con código `error` y mensaje, y datos inválidos devuelven `422`.
