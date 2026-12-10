# Déploiement

## 1. Ce qu'on a chez Infomaniak (constaté le 7 déc. 2026, lecture seule)

- Hébergement Web partagé (compte 619909), **partagé avec d'autres sites sans lien avec LGG**.
- Sites LGG : `letsgogyms.com`, `abc.letsgogyms.com`, `calavi.letsgogyms.com`,
  `fds.letsgogyms.com`, `fidjrosse.letsgogyms.com`. 11 sites sur 20 utilisés.
- PHP 8.5, Apache 2.4, MariaDB 10.6. Racine des sites sous `/sites/<domaine>/`.
- Accès SSH/SFTP existant. **Sur cet hébergement, tout utilisateur SSH voit tout l'hébergement**
  (y compris les sites qui ne sont pas LGG) : Infomaniak ne permet de restreindre à un dossier
  que les comptes FTP sans SSH. Le compte de déploiement `nogym_deploy` a donc une clé dédiée,
  stockée uniquement dans les secrets GitHub, révocable à tout moment.

Ces versions conviennent à Laravel 13 (PHP 8.3 minimum).

Extensions PHP utilisées en plus de celles de Laravel : `sodium` (licence) et `gd` avec WebP
(images du site, recadrées et allégées dans le Studio). Les deux sont actives chez Infomaniak.
Les images téléversées vivent dans `shared/storage/app/public/site/`, servies par le lien
`public/storage` (`artisan storage:link`, fait à chaque déploiement).

## 2. Environnements

| Environnement | Adresse proposée | Déclencheur | Données |
|---|---|---|---|
| Local | `nogym.test` | — | fictives (`DemoSeeder`) |
| Production | `letsgogyms.com` | chaque merge sur `main` (décision du 8 déc. 2026 : pas de recette séparée) | réelles |

Base de données : `5k10f_nogym`, utilisateur `5k10f_nogym`, hôte `5k10f.myd.infomaniak.com`.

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
/sites/letsgogyms.com/app/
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

- **Une tâche cron obligatoire**, toutes les minutes (Manager → Hébergement → Tâches planifiées) :
  ```
  * * * * * cd /home/clients/<home>/sites/letsgogyms.com/app/current && /opt/php8.4/bin/php artisan schedule:run >> /dev/null 2>&1
  ```
- Le planificateur (`routes/console.php`) vide la file d'attente (`queue:work --stop-when-empty`),
  envoie les résumés du soir et escalade les éléments à traiter. Sans cette tâche, les
  notifications in-app fonctionnent mais aucun e-mail ne part.
- Si le volume l'exige plus tard (contrôle d'accès en temps réel), passage à un Cloud Server.

## 5. Ce qu'il faut préparer une fois (côté Infomaniak et GitHub)

1. Base MariaDB `5k10f_nogym` et son utilisateur (droits complets sur cette base seulement).
2. Utilisateur SSH `5k10f_nogym_deploy`, avec une clé SSH générée pour le déploiement.
3. Au premier déploiement : changer la racine du site `letsgogyms.com` de
   `/sites/letsgogyms.com/public` vers `/sites/letsgogyms.com/app/current/public`.
   L'ancien contenu reste en place : remettre l'ancienne racine suffit pour revenir en arrière.
4. Dans GitHub → Settings → Environments, créer `production` avec les secrets :
   `SSH_HOST`, `SSH_USER`, `SSH_PRIVATE_KEY`, `SSH_KNOWN_HOSTS`, `DEPLOY_PATH`,
   et les variables `PHP_BIN` (chemin de PHP 8.4+ en ligne de commande) et `APP_URL`.
5. Mettre la variable de dépôt `DEPLOY_ENABLED=true`.

## 5 bis. Premier propriétaire d'une installation

Une fois l'application déployée, en SSH dans le dossier `current` :

```bash
/opt/php8.4/bin/php artisan identity:create-owner proprietaire@exemple.com "Nom Prénom"
```

La commande affiche un lien valable 7 jours : la personne l'ouvre et choisit elle-même son
mot de passe (aucun mot de passe ne passe par la console). Elle refuse de servir une deuxième
fois : les membres suivants sont invités depuis l'application.

Lien perdu ou e-mail non reçu : `/opt/php8.4/bin/php artisan identity:password-link adresse@exemple.com`
affiche un nouveau lien (l'ancien ne marche plus).

## 5 bis bis. Clé de licence

La licence se génère sur le poste de l'éditeur, jamais sur un serveur client, avec
`tools/licence/nogym-licence.php` (PHP 8.3+ avec sodium) :

```bash
# Une seule fois : paire de clés de l'éditeur (la clé privée reste dans ~/.nogym, chmod 600)
php tools/licence/nogym-licence.php keygen ~/.nogym
# Pour chaque installation
php tools/licence/nogym-licence.php sign --secret ~/.nogym/editeur.secret \
  --installation letsgogym-prod --domain letsgogyms.com --branches 2 \
  --expires 2027-12-31 --modules online_payments
```

Les trois lignes affichées (`LICENCE_PUBLIC_KEY`, `LICENCE_INSTALLATION_ID`, `LICENCE_KEY`) vont dans
`shared/.env`, puis `artisan optimize`. Perdre la clé privée oblige à refaire toutes les licences :
en garder une copie hors ligne.

## 5 ter. Paiement en ligne (FedaPay, KkiaPay)

Le paiement en ligne doit figurer dans la licence (module `online_payments`). Chaque fournisseur
s'active ensuite dans l'application (**Paiement en ligne**) ; ses clés restent dans `shared/.env`,
saisies par l'exploitant, puis `artisan optimize` :

| Variable | Où la trouver |
|---|---|
| `FEDAPAY_SANDBOX` | `true` pour les essais, `false` en réel |
| `FEDAPAY_SECRET_KEY` | Tableau de bord FedaPay → Développeurs → clé secrète (test ou réelle) |
| `FEDAPAY_WEBHOOK_SECRET` | FedaPay → Webhooks → l'adresse affichée dans l'écran Paiement en ligne → clé secrète |
| `KKIAPAY_SANDBOX` | `true` pour les essais, `false` en réel |
| `KKIAPAY_PUBLIC_KEY`, `KKIAPAY_PRIVATE_KEY`, `KKIAPAY_SECRET` | Tableau de bord KkiaPay → Développeurs → clés API |
| `KKIAPAY_WEBHOOK_SECRET` | KkiaPay → Webhooks : l'adresse affichée dans l'écran, et un secret choisi par vous |

Un paiement n'est encaissé qu'après relecture de la transaction chez le fournisseur (montant,
devise et paiement visé vérifiés). Le bouton « Faire un paiement d'essai » envoie 100 F CFA.

## 6. Vérifications après chaque déploiement

- `GET /up` répond 200 (vérifié par le workflow ; s'il échoue, le workflow est rouge et on lance « Rollback »).
- Le numéro de version (commit) est affiché dans le pied de page de l'administration.

