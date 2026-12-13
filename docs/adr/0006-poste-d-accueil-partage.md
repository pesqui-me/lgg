# 0006 — Poste d'accueil partagé : verrou, nom et code personnel

Statut : acceptée (13 déc. 2026, module 0, PR 3).

## Contexte

À l'accueil, plusieurs personnes se relaient sur le même ordinateur ou la même tablette. Dans
nogymv2, on se déconnecte et se reconnecte avec e-mail et mot de passe, ou bien on reste sur la
session d'un collègue : les ventes et les entrées sont alors attribuées à la mauvaise personne.
La fiche de cadrage du module 0 (validée le 13 déc. 2026) demande un poste partagé : l'écran se
verrouille, on touche son nom, on tape un code personnel de 4 à 6 chiffres.

## Décision

- **Déclarer un poste** : un admin (permission `identity.manage_stations`, propriétaire et
  direction) donne un nom au poste depuis l'appareil lui-même (« Accueil Calavi »). L'appareil
  reçoit un jeton aléatoire de 48 caractères dans un cookie chiffré `ng_station` (400 jours) ; la
  table `stations` n'en garde que l'empreinte SHA-256, avec la succursale. Retirer le poste rend
  le cookie inutile.
- **Écran verrouillé** (`/poste`) : l'équipe de la succursale qui a choisi un code, la dernière
  personne en premier ; heure, date, « Verrouillé à … ». On touche son nom, on tape son code
  sur un pavé (ou au clavier).
- **Code personnel** : 4 à 6 chiffres, haché comme un mot de passe (`staff.station_pin`) ; les
  suites trop simples (1111, 1234, 9876) sont refusées. Chacun le choisit dans « Mon compte » ;
  une invitation qui donne un rôle en succursale y mène directement.
- **Erreurs** : 5 codes faux bloquent la personne 5 minutes sur ce poste (limiteur de Laravel) ;
  un gérant peut la débloquer plus tôt, ou effacer son code s'il est oublié. C'est la règle de
  la fiche de cadrage ; la maquette montrait « 3 erreurs, déblocage par le gérant », qui
  dépendait trop de la présence du gérant.
- **Verrou automatique** après 5 minutes sans geste (réglage de succursale
  `identity.station_lock_minutes`, 1 à 60). Le navigateur compte l'inactivité réelle (souris,
  clavier, toucher) et l'envoie au serveur dans l'en-tête `X-Ng-Idle` ; le serveur verrouille
  aussi de lui-même si plus rien n'arrive. Un bouton « Verrouiller le poste » est toujours
  visible, et « Se déconnecter » verrouille au lieu de fermer.
- **Droits limités sur un poste** : quel que soit le rôle de la personne, seuls l'accueil et la
  caisse restent ouverts (clients, droits d'accès, ventes, commandes en ligne). Les réglages
  demandent une vraie connexion sur un appareil personnel. La succursale est celle du poste.
- **Pas de code e-mail sur un poste** : l'appareil a été déclaré par un admin, le code personnel
  suffit. Une connexion par e-mail sur un appareil déclaré passe aussi en mode poste.
- Aucune dépendance ajoutée.

## Conséquences

- Chaque vente et chaque entrée sont attribuées à la bonne personne sans ralentir l'accueil.
- Un gérant voit la page « Postes d'accueil » pour débloquer ou effacer un code de son équipe ;
  seuls les admins déclarent et retirent des postes.
- Plus tard : déverrouiller par badge ou empreinte (module Accès), et l'historique des
  ouvertures du poste dans le journal d'activité.
