# ADR 0004: Usuarios, roles y permisos por organización

- **Estado:** aceptada
- **Fase:** 3a

## Contexto

La plataforma es multitenant (ADR 0003). Hace falta saber quién es cada usuario y qué puede hacer **dentro de cada organización**. El login con Symfony Security y los tokens de API se tratan después (3b y fase posterior).

## Decisión

1. **El usuario es global** (`users`, PostgreSQL). Su relación con una organización es una `Membership` (`memberships`) con un `Role`. Un usuario puede estar en varias organizaciones con roles distintos; el rol no es un atributo del usuario.
2. **Roles fijos como enum del dominio** (`Admin`, `Developer`, `Viewer`) y **permisos como enum** (`projects.view`, `projects.register`, `members.manage` y, desde la Fase 5, `repositories.sync`). La matriz rol → permisos está en `Role::permissions()`: el administrador tiene todos, el *developer* puede ver, registrar proyectos y sincronizar repositorios, y el *viewer* solo ve.
3. **La autorización se aplica en la capa Application** (`OrganizationAccess::assertCan`), antes de cualquier lectura o escritura. Así la regla se prueba sin HTTP y la UI/API futuras no pueden saltársela. `OrganizationVoter` (Fase 4) existe solo para `is_granted` en las plantillas: oculta controles y delega en `Role::can`, pero nunca sustituye la comprobación del caso de uso (ver ADR 0007).
4. **Denegar por defecto y no filtrar información:** un no miembro y un miembro sin permiso reciben la misma `AccessDenied`, con mensaje genérico.
5. **Invariante:** toda organización conserva al menos un administrador. El creador queda como primer admin y no se puede degradar ni expulsar al último.
6. **Contraseñas:** solo se guarda el hash (`NativePasswordHasher`, algoritmo `auto`). Política NIST: longitud 12–128, sin reglas de composición. El hasher es un puerto del dominio con adaptador en Infrastructure.
7. **Email normalizado** (minúsculas, recortado) y único.

## Alternativas descartadas

- *Rol en `users`*: impide pertenecer a varias organizaciones.
- *Roles configurables en base de datos*: complejidad que el MVP no necesita.
- *Autorizar solo en controladores*: se puede olvidar en un nuevo punto de entrada.

## Consecuencias

- El actor (`actorId`) viaja en cada comando/consulta; en 3b saldrá del usuario autenticado, nunca del cliente.
- Los eventos de proyecto registran `registeredBy` para auditoría.
- **Duplicados simultáneos:** los índices únicos son la garantía final; los repositorios Doctrine traducen la violación al error del dominio en lugar de dar un 500.
- **Alta atómica:** la organización y la pertenencia de su administrador se guardan en una sola transacción; lo mismo el usuario y su organización en `app:user:create`.
- **Límite conocido:** la comprobación del último admin no es atómica; dos peticiones simultáneas podrían dejar la organización sin admin. Se aborda con bloqueo de fila o restricción en BD cuando haya concurrencia real.
- Fuera de alcance aquí: enumeración de usuarios en el registro (mensaje de email duplicado), *rate limiting*, CSRF y sesiones (3b).
