# Déploiement

## 1. Ce qu'on a chez Infomaniak (constaté le 7 déc. 2026, lecture seule)

- Hébergement Web partagé (compte 619909), **partagé avec d'autres sites sans lien avec LGG**.
- Sites LGG : `letsgogyms.com`, `abc.letsgogyms.com`, `calavi.letsgogyms.com`,
  `fds.letsgogyms.com`, `fidjrosse.letsgogyms.com`. 11 sites sur 20 utilisés.
- PHP 8.5, Apache 2.4, MariaDB 10.6. Racine des sites sous `/sites/<domaine>/`.
- Accès SSH/SFTP existant, mais **les 3 utilisateurs SSH actuels ont accès à tout l'hébergement**
  (dossier `/`), y compris aux sites qui ne sont pas LGG.

Ces versions conviennent à Laravel 13 (PHP 8.3 minimum).

## 2. Environnements

| Environnement | Adresse proposée | Déclencheur | Données |
|---|---|---|---|
| Local | `nogym.test` | — | fictives (`DemoSeeder`) |
| Recette | `recette.letsgogyms.com` | chaque merge sur `main` | fictives, remises à zéro à la demande |
| Production | `letsgogyms.com` (puis les espaces de gestion) | tag `v*` | réelles |

abc et fds (nogymv2) ne sont **jamais** touchés par ce pipeline.

## 3. Principe : on construit dans GitHub, on copie sur Infomaniak

L'hébergement partagé ne doit rien compiler. GitHub Actions :

1. installe les dépendances PHP sans outils de dev, compile le front (Vite) ;
2. lance lint, analyse et tests (le déploiement n'a lieu que si tout est vert) ;
3. copie la version par `rsync` dans un nouveau dossier `releases/<horodatage>` ;
4. relie `.env` et `storage` partagés, lance `migrate --force` et les caches Laravel ;
5. bascule le lien `current` vers la nouvelle version (sans coupure) ;
6. garde les 5 dernières versions pour revenir en arrière en une commande.

Arborescence sur le serveur :

```
/sites/recette.letsgogyms.com/
├── current -> releases/20261207-153000     # racine web du site = current/public
├── releases/
│   ├── 20261207-153000/
│   └── …
└── shared/
    ├── .env                                # créé une fois à la main, jamais dans Git
    └── storage/
```

Retour arrière : relancer le workflow « Rollback » (repointe `current` sur la version précédente).
Les migrations ne sont jamais annulées : une erreur de schéma se corrige par une nouvelle migration.

## 4. Tâches planifiées et files d'attente

Pas de processus permanent sur un hébergement partagé :

- Planificateur Infomaniak : `php current/artisan schedule:run` à la fréquence minimale permise.
- Les jobs en file (e-mails, reçus PDF, webhooks) tournent via `queue:work --stop-when-empty`
  lancé par le planificateur Laravel.
- Si le volume l'exige plus tard (contrôle d'accès en temps réel), passage à un Cloud Server.

## 5. Ce qu'il faut préparer une fois (côté Infomaniak et GitHub)

1. Créer le site `recette.letsgogyms.com` sur l'hébergement, racine `current/public`.
2. Créer une base MariaDB dédiée `nogym_recette` et son utilisateur.
3. Créer un **utilisateur SSH dédié, limité au dossier du site NOGYM** (pas d'accès à `/`).
4. Ajouter sa clé publique de déploiement côté Infomaniak.
5. Dans GitHub → Settings → Environments, créer `recette` puis `production` avec les secrets :
   `SSH_HOST`, `SSH_USER`, `SSH_PRIVATE_KEY`, `SSH_KNOWN_HOSTS`, `DEPLOY_PATH`,
   et les variables `PHP_BIN` (chemin de PHP 8.4+ en ligne de commande) et `APP_URL`.
6. Mettre la variable de dépôt `DEPLOY_ENABLED=true`.
7. Protéger l'environnement `production` (approbation manuelle avant déploiement).

## 6. Vérifications après chaque déploiement

- `GET /up` répond 200 (vérifié par le workflow ; s'il échoue, le workflow est rouge et on lance « Rollback »).
- Le numéro de version (tag ou commit) est affiché dans le pied de page de l'administration.
