# API de admisión, citas y turnos — Punto 6

Base: `/api/v1/hospitals/{hospital}`. Todas las rutas requieren `Authorization: Bearer <token>` de Sanctum y una membresía activa en la sede indicada. Los conflictos de horario, idempotencia o estado responden `409`; las entradas inválidas responden `422`.

## Admisiones

| Método y ruta | Permiso | Descripción |
|---|---|---|
| `POST /admissions` | `admissions.manage` | Registra la llegada y crea episodio, ficha y primer turno. |
| `GET /admissions/{episode}` | `admissions.manage` | Consulta la admisión por episodio. |
| `GET /admissions/tickets/{ficha}` | `admissions.manage` | Consulta la admisión asociada a una ficha. |
| `POST /appointments/{appointment}/arrival` | `admissions.manage` | Registra la llegada de una cita usando el mismo servicio de admisión. |

`POST /admissions` acepta exactamente un identificador de paciente (`paciente_id`, `codigo_temporal` o `cita_id`), una cola activa, el tipo de episodio y el motivo opcional. Envíe una clave UUID estable en el encabezado `Idempotency-Key`; repetir la misma solicitud devuelve la ficha ya creada. Reutilizar la clave con datos diferentes responde `409 idempotency_key_reused`. Para `tipo: "emergencia"` se crea el ingreso de emergencia con `modo_llegada` opcional (`a_pie`, `ambulancia`, `referido`, `transferido`, `otro`) y `procedencia` opcional. Esta integración no crea evaluación ni triaje.

```http
POST /api/v1/hospitals/1/admissions
Authorization: Bearer <token>
Idempotency-Key: 8b74eeb1-9e93-45e1-b265-4da5f09f3190
Content-Type: application/json

{
  "paciente_id": 25,
  "cola_atencion_id": 3,
  "tipo": "ambulatorio",
  "motivo_ingreso": "Consulta de demostración"
}
```

Para una identidad temporal, sustituya `paciente_id` por `codigo_temporal`. Si la solicitud está vinculada a una cita, use `cita_id`; el servidor obtiene el paciente desde la cita y comprueba la sede y el servicio.

La respuesta `201` contiene `data.episodio_id`, el paciente en el formato seguro del padrón, la ficha numerada y los turnos asociados. Los documentos siguen enmascarados.

Ejemplo de respuesta:

```json
{
  "data": {
    "episodio_id": 41,
    "hospital_id": 1,
    "codigo_episodio": "EP-2026-0041",
    "tipo": "ambulatorio",
    "estado": "abierto",
    "motivo_ingreso": "Consulta de demostración",
    "iniciado_en": "2026-12-08T13:30:00+00:00",
    "emergencia_ingreso_id": null,
    "paciente": {
      "id": 25,
      "codigo_paciente": "PAC-0025",
      "nombres": "Paciente",
      "apellidos": "Demostración",
      "segundo_apellido": null,
      "fecha_nacimiento": "1990-01-15",
      "sexo": "femenino",
      "genero": null,
      "nacionalidad": "BO",
      "estado_identidad": "verificada",
      "estado": "activo",
      "documentos": [
        {
          "tipo_documento": "ci",
          "pais_emisor": "BO",
          "numero_enmascarado": "****42",
          "tiene_complemento": false,
          "es_principal": true,
          "verificado": true
        }
      ]
    },
    "ficha": {
      "id": 73,
      "numero": "A-20261208-0042",
      "fecha_emision": "2026-12-08",
      "estado": "emitida",
      "turnos": [
        {
          "id": 92,
          "ficha_id": 73,
          "cola_atencion_id": 3,
          "estado": "waiting",
          "numero_intento": 1,
          "fecha": "2026-12-08",
          "numero": 42,
          "prefijo": "A",
          "prioridad": 0,
          "ingresado_en": "2026-12-08T13:30:00+00:00",
          "iniciado_en": null,
          "finalizado_en": null,
          "llamados": []
        }
      ]
    }
  }
}
```

## Citas

| Método y ruta | Permiso | Descripción |
|---|---|---|
| `GET /appointments/availability?fecha=YYYY-MM-DD&medico_id=...` | `appointments.manage` | Consulta horarios libres; admite filtros de médico, especialidad y servicio. |
| `GET /appointments?fecha=...&paciente_id=...&medico_id=...&estado=...` | `appointments.manage` | Busca citas por fecha local de sede, paciente, profesional o estado. |
| `POST /appointments` | `appointments.manage` | Crea una cita para un paciente registrado en el padrón. |
| `GET /appointments/{appointment}` | `appointments.manage` | Consulta una cita. |
| `POST /appointments/{appointment}/confirm` | `appointments.manage` | Confirma una cita programada. |
| `POST /appointments/{appointment}/reschedule` | `appointments.manage` | Reprograma una cita programada o confirmada. |
| `POST /appointments/{appointment}/cancel` | `appointments.manage` | Cancela una cita y exige motivo. |
| `POST /appointments/{appointment}/attendance` | `appointments.manage` | Marca asistencia tras registrar la llegada. |
| `POST /appointments/{appointment}/no-show` | `appointments.manage` | Marca inasistencia de una cita pendiente. |

La disponibilidad devuelve intervalos ISO-8601 con offset de la sede. Para crear y reprogramar, envíe `horario_atencion_id`, `fecha` y `hora_inicio` en la zona local de la sede; la duración se toma del horario configurado. No se acepta una duración arbitraria.

```json
{
  "paciente_id": 25,
  "horario_atencion_id": 12,
  "fecha": "2026-12-08",
  "hora_inicio": "09:30",
  "motivo": "Consulta de demostración"
}
```

La cita toma médico, especialidad y servicio del horario. La capacidad del horario, el médico, el consultorio y el propio paciente se verifican bajo bloqueos transaccionales PostgreSQL; no se permiten solapamientos fuera de la capacidad. Los cambios de horario y estado quedan registrados en auditoría.

## Fichas y turnos

| Método y ruta | Permiso | Descripción |
|---|---|---|
| `GET /admissions/tickets/{ficha}` | `admissions.manage` | Consulta ficha y estado de sus turnos. |
| `GET /turns/{turn}` | `turns.manage` | Consulta un turno y sus llamados. |
| `POST /turns/{turn}/call` | `turns.manage` | Llama o vuelve a llamar; acepta `consultorio_id` opcional. |
| `POST /turns/{turn}/start` | `turns.manage` | Pasa de llamado a atención y registra la hora de inicio. |
| `POST /turns/{turn}/complete` | `turns.manage` | Finaliza un turno en atención. |
| `POST /turns/{turn}/cancel` | `turns.manage` | Cancela un turno en espera o llamado. |
| `POST /turns/{turn}/no-show` | `turns.manage` | Marca que no hubo respuesta al llamado. |
| `PATCH /turns/{turn}/priority` | `turns.priority.manage` | Ajusta prioridad numérica conforme a autorización local. |
| `GET /waiting-screen?servicio_hospitalario_id=...` | `turns.display` | Datos mínimos de espera para pantallas; no es una interfaz visual. |

Transiciones del turno: `waiting → called → in_service → completed`. Desde `waiting` o `called` se permite `cancelled` o `no_show`; estados terminales no se reabren. Los llamados y resultados se conservan en secuencia. La ficha pasa a atención y se cierra cuando sus turnos terminan.

`GET /waiting-screen` devuelve solo `numero_ficha`, código de turno, estado, consultorio y hora de llamado. Aunque la respuesta sea apta para una pantalla pública, el endpoint sigue protegido con Sanctum y `turns.display`; no incluye nombres, documentos, diagnóstico, paciente ni episodio.

Ejemplo de respuesta:

```json
{
  "data": [
    {
      "numero_ficha": "A-20261208-0042",
      "turno": "A42",
      "estado": "called",
      "consultorio": "Consultorio 2",
      "llamado_en": "2026-12-08T13:42:00+00:00"
    }
  ]
}
```

## Estados y reglas operativas

- Cita: `programada → confirmada → registrada → completada`; también puede terminar como `cancelada` o `ausente` desde los estados pendientes permitidos.
- Episodio: se crea como `abierto`; el cierre clínico corresponde a los módulos posteriores.
- Ficha: `emitida → en_atencion → completada`, `cancelada` o `ausente`, según sus turnos.
- Turno: transiciones validadas contra el catálogo `estados_atencion`.
- La prioridad inicial es `0`; la asignación manual requiere `turns.priority.manage`. La priorización clínica automatizada queda fuera del Punto 6 y del alcance anterior al triaje.

La migración aditiva `2026_12_05_231000_extend_admissions_workflow` añade clave idempotente por sede a episodios, motivo de cancelación a citas y consultorio de destino a cada evento de llamado. No altera ni reconstruye las migraciones existentes.
