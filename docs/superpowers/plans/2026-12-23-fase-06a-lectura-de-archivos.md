# Fase 6a · Lectura de archivos PHP — plan

**Objetivo:** listar y leer archivos PHP de un repositorio público de GitHub.
**Diseño:** `docs/superpowers/specs/2026-12-23-fase-06-analisis-con-ia-design.md`

## Restricciones
- Máximo 12.000 bytes por archivo (`SourceFileReader::MAX_BYTES`).
- Se excluyen `vendor/`, `node_modules/` y `var/`. Máximo 500 archivos en la lista, ordenados por ruta.
- Mensajes al usuario sin URL, cuerpo ni detalles del fallo.

## Interfaces (`App\Git\Domain`)
- `SourceFileReader::phpFiles(RepositoryRef $ref): list<SourceFile>`
- `SourceFileReader::read(RepositoryRef $ref, string $path): SourceFileContent`
- `SourceFile(string $path, string $sha, int $size)`
- `SourceFileContent(string $path, string $sha, string $content)`
- `SourceFileNotFound::create()`, `SourceFileTooLarge::create()`

## Tareas
- [ ] 1. Pruebas en `tests/Unit/Git/Infrastructure/GitHubSourceFileReaderTest.php` y verlas fallar.
- [ ] 2. Tipos de dominio.
- [ ] 3. `GitHubApi` (petición y errores, sacado de `GitHubRepositoryReader`; sus pruebas siguen en verde).
- [ ] 4. `GitHubSourceFileReader` y alias en `config/services.yaml`.
- [ ] 5. `composer cs:fix` y `composer qa`.

## Casos a vigilar
Árbol truncado por GitHub; repositorio vacío; rutas con `..`; contenido no UTF-8; límite de 60 peticiones/hora.
