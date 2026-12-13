# 0005 — Connexion de l'équipe : code par e-mail et appareil de confiance

Statut : acceptée (13 déc. 2026, module 0). Remplace la piste « bibliothèque TOTP » évoquée dans
l'ADR 0003.

## Contexte

nogymv2 protège déjà la connexion par un code envoyé par e-mail, et l'équipe y est habituée. Une
application d'authentification (TOTP) demanderait d'installer une application, de scanner un
QR code et de gérer la perte du téléphone : trop lourd pour un club, et une régression d'usage
par rapport à l'existant. Le module 0 (fiche de cadrage validée le 13 déc. 2026) demande de
garder ce code, en mieux, sans ajouter de dépendance.

## Décision

- **Deux étapes pour la direction et les gérants** (rôles propriétaire, direction, gérant) :
  mot de passe, puis code à 6 chiffres reçu par e-mail. L'accueil, la caisse et les coachs se
  connectent avec le mot de passe seul (le poste partagé, PR 3, leur ajoute un code personnel).
- Le code est **obligatoire pour les admins** (propriétaire, direction) et **réglable pour les
  gérants** : réglage d'organisation `identity.manager_login_code` (oui par défaut), décision D1
  de la fiche du module 0.
- **Le code** : valable 10 minutes, 3 essais, un nouvel envoi au plus toutes les 60 secondes. Le
  cache ne garde que son empreinte HMAC (clé de l'application), jamais le code en clair. Au 3e
  code faux, le code est annulé : il faut se reconnecter.
- **Appareil de confiance 30 jours** (case cochée par défaut, à décocher sur un ordinateur
  partagé) : un jeton aléatoire de 48 caractères dans un cookie chiffré `ng_device` (httpOnly) ;
  la table `staff_trusted_devices` n'en garde que l'empreinte SHA-256, avec le navigateur et la
  date de dernier usage. Les appareils expirés sont oubliés au fil des nouvelles confiances.
- Le mot de passe est vérifié **avant** l'envoi du code, et la session n'est ouverte qu'après le
  code : entre les deux, seule une « connexion en attente » (10 minutes) est gardée en session.
- Aucune dépendance ajoutée : `random_int`, `hash_hmac`, le cache et le courrier de Laravel.

## Conséquences

- La sécurité de la 2e étape repose sur la boîte e-mail de la personne : on le dit dans l'e-mail
  (« si vous n'essayez pas de vous connecter, prévenez votre responsable »).
- Il faut un envoi d'e-mail fiable en production (en place depuis le 10 déc. 2026).
- Plus tard : la liste « Mes appareils » (retirer un appareil) et la connexion par empreinte ou
  visage (passkeys, `laravel/passkeys`) feront l'objet de leur propre PR et de leur ADR.
