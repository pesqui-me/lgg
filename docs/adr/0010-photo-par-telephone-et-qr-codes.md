# 0010 — Photo par le téléphone d'un collègue et QR codes générés dans le navigateur

Statut : acceptée (14 déc. 2026, module 1)

## Contexte

La fiche de cadrage du module Clients (décision 2) demande qu'un collègue puisse prendre la photo
d'un client avec son téléphone quand la webcam du poste est trop loin ou absente. La photo doit
arriver toute seule sur le poste, sans compte à ouvrir sur le téléphone. Les modules suivants ont
aussi besoin de QR codes : l'affiche de pré-inscription (PR 3) et les cartes de membre (PR 8).

## Décision

### Un lien à usage unique, valable 10 minutes

- Le poste demande un lien (`POST /admin/clients/photo-relais`, droit `clients.manage`). Le jeton
  de 40 caractères n'est rendu qu'une fois ; la table `photo_relays` n'en garde que l'empreinte
  SHA-256.
- Le téléphone ouvre `/photo/{jeton}` : une page sans compte, limitée à 30 requêtes par minute,
  qui ne montre que le prénom et l'initiale du client, et celui ou celle qui demande.
- Une seule photo par lien. Elle est réduite à 1 600 px au plus et réencodée en JPEG par le
  serveur (plus de métadonnées), sur le disque privé.
- Le poste demande l'état toutes les 2 secondes. Dès que la photo est arrivée, il la récupère
  (le fichier temporaire est effacé aussitôt) et la fait passer par les mêmes étapes que la
  webcam : vérifier, recadrer, enregistrer.
- Un membre n'a qu'un lien à la fois. Fermer la fenêtre ou changer d'onglet éteint le lien. Les
  liens oubliés depuis plus d'une heure sont effacés, photo comprise, à l'ouverture d'un lien
  suivant : pas de tâche planifiée nécessaire.
- L'état (en attente, reçue, récupérée, expirée) se calcule à partir des dates ; il n'est pas stocké.

On n'utilise ni WebSocket ni service tiers : l'hébergement mutualisé n'en a pas besoin, et
2 requêtes légères par seconde pendant au plus 10 minutes ne coûtent rien.

### QR codes dessinés par `zxing-wasm`

- Le QR code est dessiné dans le navigateur par le module d'écriture de **`zxing-wasm` 3.1.9**,
  déjà présent pour la lecture (ADR 0008). Aucune nouvelle dépendance.
- Le fichier `zxing_writer.wasm` (environ 320 Ko compressés) est servi par l'application via
  Vite, jamais par un CDN, et chargé seulement au premier QR code affiché.
- Le même module sait dessiner le Code 128 : il servira aux cartes de membre.

## Conséquences

- Le téléphone a besoin de la caméra du navigateur, donc d'une adresse en HTTPS (c'est le cas en
  production). Sinon, la page propose « Ouvrir l'appareil photo » (champ fichier avec `capture`).
- Une nouvelle entrée Vite, `resources/js/relay.js`, garde la page du téléphone légère (4 Ko).
