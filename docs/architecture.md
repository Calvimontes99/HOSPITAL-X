# Arquitectura inicial

## Capas

- **Presentacion:** Vue 3 con Vite durante desarrollo y archivos estaticos detras de Nginx en produccion.
- **Negocio:** API REST de Laravel. Los modulos se separaran por dominio en `app/Domain`; controladores versionados adaptaran HTTP y delegaran las reglas a servicios.
- **Datos:** modelos Eloquent y persistencia PostgreSQL. Repositorios solo se agregaran cuando resuelvan una necesidad concreta.

## Limites de dominio previstos

La estructura inicial deja espacio para admision, pacientes, atencion clinica, laboratorio, farmacia, internacion, facturacion y administracion. No se crean modelos, tablas ni reglas de esos modulos en este punto.

## Aislamiento por sede

Los datos hospitalarios tendran `hospital_id` donde corresponda. El backend derivara las sedes permitidas de la identidad autenticada y aplicara autorizacion y filtrado en las consultas; nunca confiara en un `hospital_id` recibido sin validar desde el frontend. Las politicas y restricciones de base de datos se implementaran junto con el modelo de datos.

## Contenedores

- `app`: PHP-FPM 8.3 y Laravel.
- `nginx`: punto de entrada HTTP; enruta API hacia PHP-FPM y web hacia Vue.
- `frontend`: Vite para desarrollo.
- `postgres`: base de datos PostgreSQL con volumen persistente.
- `redis`: cache y cola con persistencia habilitada.

Compose mantiene los servicios en una red privada. Solo los puertos de desarrollo necesarios se publican en el host.
