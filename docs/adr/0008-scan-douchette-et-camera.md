# 0008 — Scan à la douchette et à la caméra

Statut : acceptée (14 déc. 2026, module 0)

## Contexte

La fiche de cadrage du module 0 (D7) demande un scan possible partout. Une carte passée à la
douchette ou devant la caméra doit ouvrir la fiche du client en moins d'une seconde. La fiche
montre la photo, le nom, le statut en couleur, les jours restants et un geste d'un clic. Le son
diffère selon que l'accès est accepté ou refusé. Un refus dit pourquoi, et un code inconnu
propose « Chercher » ou « Créer le client ».

La douchette se comporte comme un clavier : elle tape le code très vite, puis Entrée. Côté
caméra, le lecteur de codes du navigateur (`BarcodeDetector`) n'existe pas partout :

| Navigateur | `BarcodeDetector` en décembre 2026 |
|---|---|
| Chrome sur Android | oui |
| Chrome sur ordinateur | partiel, absent sous Linux |
| Safari sur iOS (17 à 27.2) | désactivé par défaut |
| Firefox | absent |

## Décision

### Douchette

Un seul écouteur clavier, dans `resources/js/app.js`, tourne sur tous les écrans.

- **Reconnaissance d'un scan** : au moins 4 caractères, chacun à moins de 45 ms du précédent,
  puis Entrée.
- **Effet** : l'Entrée est arrêtée, le champ où les caractères sont tombés retrouve sa valeur,
  et l'événement `ng-scan` part.
- **Exception** : un champ marqué `data-scan-field` garde ce qu'on y scanne.

### Caméra

- On utilise le `BarcodeDetector` du navigateur s'il lit au moins le QR code et le Code 128.
- Sinon, on charge à la demande le paquet npm **`barcode-detector` 3.2.6** (MIT). C'est le
  même `BarcodeDetector`, bâti sur ZXing compilé en WebAssembly (**`zxing-wasm` 3.1.9**, MIT).
- Le fichier `.wasm` est servi par l'application, via Vite. Il n'est **jamais** téléchargé depuis
  un CDN, pour respecter la vie privée, le hors-ligne et les réseaux filtrés des clubs.
- Ce lecteur pèse environ 420 Ko compressés. On ne le charge qu'au premier scan à la caméra,
  sur un appareil dont le navigateur ne lit pas lui-même les codes.

### Verdict

- Le verdict vient du contrat `App\Support\Clients\ClientAccess`, fourni par le module des droits
  d'accès (`AccessChecks`). Il dit :
  - si l'accès est autorisé, en pause, possible seulement dans une autre succursale, pas encore
    commencé, expiré, ou s'il n'y a aucun abonnement ;
  - les dates ;
  - l'offre à revendre ici pour renouveler.
- La ligne de statut de la barre de commande (`ClientStatuses`) s'appuie désormais sur ce même
  contrat.
- Un droit « toutes succursales » vaut partout.

### Son

Les sons sont générés à la volée (Web Audio) : deux notes claires si l'accès est autorisé, deux
notes graves sinon, et une vibration sur téléphone. Il n'y a aucun fichier son.

### Où s'affiche la fiche

- Sur l'accueil du comptoir, la fiche est posée en haut de la page, sous les derniers scans.
- Ailleurs, elle flotte en haut à droite (en bas sur téléphone) sans bloquer l'écran.
- Un seul composant reçoit le scan sur une page donnée.

## Conséquences

- Aucune entrée n'est enregistrée pour l'instant : le scan dit seulement si on peut laisser
  entrer. L'enregistrement des passages viendra avec le module Accès (6), qui pourra se brancher
  sur le même événement.
- La caméra exige HTTPS, ce qui est déjà le cas en production, et l'accord de la personne.
- En cas de refus ou d'absence de caméra, on tape le code dans la même fenêtre.
- Les mises à jour des deux paquets se font à la main, avec cet ADR comme référence de version.
