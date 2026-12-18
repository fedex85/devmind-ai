# Git Flow en DevMind AI

| Rama | Origen | Destino | Para qué |
| --- | --- | --- | --- |
| `main` | | | Código en producción. Cada merge lleva una etiqueta de versión (`v0.1.0`). |
| `develop` | `main` | | Integración continua del trabajo. El CI se ejecuta en cada push. |
| `feature/*` | `develop` | `develop` (PR) | Una funcionalidad o fase. Ej.: `feature/fase-02-arquitectura-bases-de-datos`. |
| `release/*` | `develop` | `main` y `develop` | Estabilización de una versión. |
| `hotfix/*` | `main` | `main` y `develop` | Corrección urgente en producción. |

## Primeros pasos

```bash
sh scripts/setup-git-flow.sh        # crea main y develop con el commit inicial
git checkout -b feature/fase-02-arquitectura-bases-de-datos
```

## Convenciones
- Commits en formato [Conventional Commits](https://www.conventionalcommits.org/): `feat:`, `fix:`, `test:`, `refactor:`, `docs:`, `chore:`.
- TDD visible en el historial: primero `test:` (rojo) y después `feat:` (verde) cuando sea razonable.
- Pull requests pequeñas hacia `develop`, con el CI en verde antes de fusionar.
- Proteger `main` y `develop` en GitHub: PR obligatoria y comprobación de CI requerida.
