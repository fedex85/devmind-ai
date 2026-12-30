# Revisión de PR · R1 lista — plan

**Objetivo:** ver los pull requests abiertos de un proyecto. Todavía no se revisa nada.

1. `Git`: `PullRequest` y puerto `PullRequestReader::open()`; adaptador `GitHubPullRequestReader`. La lectura estricta del
   JSON de GitHub pasa a `GitHubJson`, compartida con `GitHubRepositoryReader`.
2. `Review`: `ListPullRequestsHandler` (permiso `projects.view`); si GitHub falla, la página lo dice.
3. Web: `/pull-requests` del proyecto y enlace desde su página.

Se piden los 100 PR actualizados más recientemente: una sola petición a GitHub por visita.
