#!/usr/bin/env sh
# Inicializa el repositorio con el modelo de ramas Git Flow (sin depender del plugin git-flow).
#   main      -> código en producción, solo recibe release/* y hotfix/*
#   develop   -> integración continua del trabajo
#   feature/* -> una rama por funcionalidad, parte de develop y vuelve a develop por PR
set -eu

if [ ! -d .git ]; then
    git init -b main
fi

if ! git rev-parse --verify HEAD >/dev/null 2>&1; then
    git add -A
    git commit -m "chore: estructura inicial de DevMind AI (fase 1)"
fi

git show-ref --verify --quiet refs/heads/develop || git branch develop main
git checkout develop

echo "Listo. Ramas: main (producción) y develop (integración)."
echo "Siguiente paso: git checkout -b feature/fase-02-arquitectura-bases-de-datos"
