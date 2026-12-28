# ADR 0005: Autenticación con formulario, sesión y CSRF

- **Estado:** aceptada
- **Fase:** 3b-1

## Contexto

Los casos de uso reciben un `actorId`. Debe salir de una identidad verificada por el servidor, no de datos enviados por el cliente. La autenticación por token de API se deja para una fase posterior.

## Decisión

1. **Symfony Security con `form_login` y sesión.** Es lo adecuado para un dashboard Twig (Fase 4) y evita inventar el mecanismo.
2. **El dominio no conoce Symfony.** `User` no implementa `UserInterface`: `SecurityUser` (Infrastructure) lo adapta y es lo único que vive en la sesión. El proveedor lee a través del puerto `UserRepository`.
3. **Contraseña:** hash con el hasher `auto` de Symfony, el mismo algoritmo que usa el registro. La sesión solo guarda una huella crc32c del hash, no el hash.
4. **CSRF** activado en el login (`enable_csrf`), con el token `authenticate`.
5. **Límite de intentos:** `login_throttling`, 5 intentos por 15 minutos por usuario+IP. Se prueba que ni la contraseña correcta pasa mientras dure el bloqueo.
6. **Sin enumeración de usuarios:** mensaje único ante credenciales inválidas, y un identificador mal formado se trata como usuario inexistente, nunca como error 500.
7. **Redirección fija tras el login** (`always_use_default_target_path`), para evitar redirecciones abiertas.
8. **Denegar por defecto:** `access_control` exige sesión en todo salvo `/health` y `/login`.
9. **Rol global único `ROLE_USER`.** Los permisos de negocio siguen siendo por organización (ADR 0004); en la 3b-2 los voters delegarán en `Role::can`.

## Consecuencias

- Las sesiones usan el almacenamiento de ficheros de PHP. Con varias instancias hará falta un almacén compartido (Redis, ya en el stack).
- El logout es `GET`, el valor por defecto de Symfony; se puede endurecer con token CSRF cuando haya interfaz.
- Mitigación parcial de enumeración por tiempos: el hash no se calcula para un email inexistente. El límite de intentos acota el riesgo; un hash ficticio queda como mejora de la Fase 9.
- Cabeceras de seguridad, política de sesión (caducidad, `cookie_secure`) y 2FA quedan para la Fase 9.
