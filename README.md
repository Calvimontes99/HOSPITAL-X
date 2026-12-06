# HOSPITAL-X

Sistema Integral de Gestión Hospitalaria en desarrollo. El backend implementa los flujos funcionales autorizados hasta el Punto 10; los módulos posteriores y las interfaces visuales completas siguen fuera de este alcance.

## Arquitectura y tecnologías

HOSPITAL-X utiliza una arquitectura monolítica modular de tres capas:

- **Presentación:** Vue 3, TypeScript y Vite para el cliente web; Nginx sirve la aplicación y enruta las solicitudes HTTP al backend.
- **Negocio:** Laravel 12 sobre PHP 8.3. Los dominios se organizan en servicios, controladores API versionados, Form Requests y Resources.
- **Datos:** PostgreSQL con Eloquent y migraciones Laravel. Redis proporciona los servicios configurados de caché y colas.

Docker Compose coordina PHP-FPM, Nginx, PostgreSQL, Redis y el servidor de desarrollo del frontend. La autorización y el aislamiento multi-sede se aplican en el backend.

## Estado funcional

El backend cubre actualmente:

1. Infraestructura y ejecución mediante Docker Compose.
2. Esquema PostgreSQL y migraciones del sistema.
3. Modelos Eloquent, relaciones y lógica de dominio.
4. Factories, catálogos y datos de demostración sintéticos.
5. Padrón de pacientes e identidades temporales.
6. Admisiones, citas, fichas, turnos y API para llamados en pantalla.
7. Triaje, enfermería y flujos de emergencia.
8. Historia Clínica Electrónica, consultas SOAP, diagnósticos, recetas y emisión de órdenes.
9. Solicitudes de internación, camas, ocupaciones, traslados y altas.
10. Recepción y procesamiento de laboratorio, estudios de imágenes, informes y archivos clínicos protegidos.

Los puntos posteriores no se declaran completos: farmacia e inventario, administración y facturación, portal del paciente y las interfaces visuales completas aún requieren su propia implementación. No hay integración real DICOM/PACS; el identificador PACS disponible es solo un campo reservado. La carpeta móvil está reservada para una futura PWA.

## Estructura del proyecto

```text
backend/       Laravel, API, dominio, modelos, migraciones, seeders y pruebas
frontend/      Cliente web Vue 3, TypeScript y Vite
movil/         Estructura reservada para una futura PWA
docker/        Configuración de Nginx y PHP
docs/          Diseño de datos y documentación de API por módulo
database/      Documentación y carpeta local reservada para respaldos
```

## Requisitos

- Docker Desktop con Docker Compose v2.
- No se requieren PHP, Composer ni Node instalados en Windows para el entorno Compose.

## Instalación y ejecución local

Desde PowerShell, en la raíz del proyecto:

```powershell
Copy-Item .env.example .env
docker compose up -d --build
docker compose ps
```

En una instalación nueva, genera la clave de Laravel una sola vez y aplica las migraciones:

```powershell
docker compose exec -T app php artisan key:generate
docker compose exec -T app php artisan migrate
```

Verifica el estado de los servicios y la API:

```powershell
docker compose ps
Invoke-WebRequest http://localhost:8080/api/v1/health
```

El frontend de desarrollo está en <http://localhost:5173> y Nginx en <http://localhost:8080>. Los datos de PostgreSQL y Redis se conservan en volúmenes Docker. Para detener los servicios sin borrar esos datos:

```powershell
docker compose down
```

`docker compose down -v` elimina los volúmenes y sus datos. Los valores del `.env.example` son exclusivamente para desarrollo local: configura credenciales y una `APP_KEY` seguras antes de cualquier despliegue. Nunca agregues `.env`, respaldos ni archivos clínicos al control de versiones.

## Pruebas

Las pruebas Laravel usan PostgreSQL y pueden ejecutarse dentro del contenedor:

```powershell
docker compose exec -T app php artisan test
```

## Documentación técnica

- [Diseño de base de datos](docs/database-design.md)
- [API de admisiones](docs/api-admissions.md)
- [API de flujos clínicos](docs/api-clinical-workflows.md)
- [API de Historia Clínica Electrónica](docs/api-electronic-health-record.md)
- [API de internación](docs/api-inpatient.md)
- [API de laboratorio e imágenes](docs/api-diagnostics.md)

## Despliegue

La configuración de producción está en `docker-compose.prod.yml`. Requiere que `APP_KEY`, `APP_URL`, `POSTGRES_DB`, `POSTGRES_USER` y `POSTGRES_PASSWORD` estén configurados con valores seguros en el entorno de despliegue. La configuración de producción no publica PostgreSQL ni Redis en el host.

### Pendiente de seguridad del contexto Docker

El `.dockerignore` actual no excluye explícitamente la base SQLite local ni el almacenamiento local de `backend/`, y `backend/Dockerfile.prod` copia ese árbol al construir la imagen. Antes de generar imágenes de producción se debe endurecer el contexto para excluir bases locales, sesiones, archivos privados y documentos clínicos. Esta protección está pendiente; la infraestructura Docker no se modificó como parte de esta preparación para Git.
