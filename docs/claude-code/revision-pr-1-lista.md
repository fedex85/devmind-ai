# Claude Code en la revisión de PR · R1 (lista)

Claude Code es la herramienta de desarrollo; en esta entrega no interviene la IA de la aplicación.

- Antes de diseñar se midieron los pull requests reales del repositorio: el #26 necesita 36 peticiones por archivos enteros y
  7 agrupando los cambios. Con ese dato se eligió qué enviar a la IA.
- El diseño se enseñó con una imagen de la pantalla antes de escribir código.
- TDD, y además el lector se probó con una respuesta real de GitHub: los 100 PR abiertos de `symfony/symfony`.
- Limpieza de paso: la lectura estricta del JSON de GitHub se comparte (`GitHubJson`), y `switchUser` deja de estar copiada en
  cuatro pruebas.
