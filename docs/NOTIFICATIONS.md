# Notifications

Validé le 9 décembre 2026 (étude nogymv2, points 3 à 6).

Un seul moteur (module `Notifications`) reçoit les événements de tous les modules et décide,
règle par règle, **qui** prévenir, **sur quel canal**, **quand** et **à partir de quel seuil**.
Tout se règle dans l'interface ; le code ne contient que les valeurs par défaut.

```
Événement (après commit)
   → Règles applicables (organisation → succursale → personne)
   → Destinataires (toujours limités à la succursale de l'événement, sauf rôle « toutes »)
   → Moment (immédiat · regroupé · résumé)  ← heures calmes
   → Canaux (in-app · push · e-mail · WhatsApp · SMS)
   → Journal d'envoi (envoyé · lu · échoué + raison)
```

Un élément « à traiter » resté sans suite repasse par les règles pour atteindre le niveau
au-dessus (escalade).

## 1. Le catalogue d'événements

Chaque module déclare ses événements notifiables dans son ServiceProvider :

- une clé stable (`finance.cash_gap_detected`) et un libellé traduit ;
- les variables utilisables dans le message (`{branch}`, `{amount}`, `{cashier}`…) ;
- les valeurs sur lesquelles une condition peut porter (`amount_minor`, `count`…) ;
- la succursale concernée (`branch_id`) ou « organisation » ;
- s'il peut produire un élément **à traiter**, et l'Action qui le traite.

Un module coupé par la licence retire ses événements du catalogue ; ses règles restent en
base mais sont inactives.

## 2. Une règle

| Champ | Contenu |
|---|---|
| Événement | une clé du catalogue |
| Destinataires | rôles, personnes nommées, ou relatif : « le caissier concerné », « le gérant de la succursale », « le client » |
| Périmètre | la succursale de l'événement (défaut) ou toutes ; un gérant ne reçoit jamais rien d'une autre succursale |
| Condition | seuil sur une valeur de l'événement (`amount_minor > 50000`), sans code |
| Canaux | in-app, push (PWA), e-mail, WhatsApp, SMS |
| Moment | immédiat · regroupé (au plus 1 message par N min) · résumé quotidien / hebdomadaire à l'heure choisie |
| Importance | information · à traiter · urgent (« urgent » passe outre les heures calmes) |
| Escalade | si l'élément à traiter n'est pas traité après N heures, prévenir le niveau au-dessus |
| Obligatoire | la personne ne peut pas couper la règle |

## 3. Qui règle quoi

- **Propriétaire (organisation)** : règles par défaut, modèles de messages dans chaque langue,
  règles obligatoires.
- **Gérant (succursale)** : surcharge seuils, heures de résumé et destinataires de sa
  succursale ; ne touche pas aux règles obligatoires.
- **Chaque personne** : ses canaux par règle, heures calmes, langue, « ne pas déranger »
  (les éléments à traiter passent alors à son remplaçant).
- **Client** : ses canaux et son accord pour les messages promotionnels (obligatoire en
  Europe). Les messages liés à son abonnement restent actifs.

## 4. Matrice par défaut

**Une visite ou une vente ordinaire ne génère aucune notification** : elles apparaissent dans
les résumés et les tableaux de bord.

| Événement | Caisse / accueil | Gérant de succursale | Propriétaire / direction | Client |
|---|---|---|---|---|
| Remise au-delà du plafond du rôle | statut de sa demande | à valider, immédiat | — | — |
| Dépense au-delà du seuil | statut de sa demande | à valider, immédiat | si > 2e seuil | — |
| Écart de caisse à la clôture | — | immédiat, **obligatoire** | si > seuil, immédiat | — |
| Dépôt du soir manquant | rappel à 18 h | si non fait à 20 h | résumé du lendemain | — |
| Refus d'accès répétés | à l'écran d'accueil | résumé quotidien | — | motif du refus |
| Droit qui expire dans 7, 3, 0 jours | liste du jour | résumé quotidien | — | lien de renouvellement |
| Demande de pause hors règles | — | à valider | — | réponse |
| Paiement en ligne reçu / échoué | — | résumé quotidien / immédiat si échec | résumé quotidien | reçu / relance |
| Stock sous le seuil | — | résumé quotidien | — | — |
| Chiffre du jour et soldes | — | résumé du soir | résumé du soir, toutes succursales | — |
| Connexion depuis un appareil inconnu | la personne concernée | — | si rôle propriétaire ou gérant | — |

**Résumé du soir : 21 h, heure de la succursale** (réglable par succursale).

## 5. Canaux

| Canal | Phase | Remarque |
|---|---|---|
| In-app (cloche) | 1 | toujours actif |
| E-mail | 1 | via le mailer Laravel |
| Push (PWA, Web Push) | 1 | abonnement par appareil |
| WhatsApp | plus tard | adaptateur `Support\Messaging\Channel`, fournisseur à choisir |
| SMS | plus tard | idem, inactif tant qu'aucun fournisseur n'est configuré |

Question ouverte : fournisseur WhatsApp / SMS déjà utilisé au Bénin.

Un envoi échoué est retenté, puis bascule sur un autre canal si la règle le prévoit.

## 6. Le centre de notifications

- Une cloche unique, deux onglets : **À traiter** (action directe : valider la dépense,
  accepter la remise) et **Informations**.
- Quand l'un des destinataires traite l'élément, il disparaît pour tous les autres.
- Journal d'envoi : canal, état (envoyé, lu, échoué), raison de l'échec.
- Les campagnes clients (relances, promotions) réutilisent les mêmes canaux et modèles, avec
  des segments prêts à l'emploi.

## 7. Règles d'implémentation

- Les notifications partent de **listeners sur les événements de domaine**, jamais d'observers
  Eloquent (pas de rafale pendant un import).
- Les événements « temporels » (expiration à J-7…) sont émis par une seule tâche quotidienne
  qui lit les dates ; aucun statut n'est stocké (règle 7 de CLAUDE.md).
- Les envois passent par la file d'attente ; un test par règle par défaut vérifie
  destinataires et périmètre (un gérant ne reçoit rien d'une autre succursale).

## 8. État de l'implémentation

| Élément | Où | État |
|---|---|---|
| Contrats (`NotifiableEvent`, `ResolvesActionItem`, `Rule`, `Condition`, catalogue) | `app/Support/Notifications` | fait |
| Règles par défaut déclarées par chaque module, surcharges organisation puis succursale | `Notifications\Queries\EffectiveRules`, `UpdateRule`, `ResetRule` | fait |
| Destinataires par rôle, personne nommée, personne concernée ; filtrage par succursale | `Notifications\Actions\Notify` | fait |
| Préférences personnelles (canaux, couper) ; règles obligatoires | `UpdatePreference` | fait |
| Canaux in-app et e-mail ; journal d'envoi ; canal non configuré noté « sauté » | `Channels/`, `Jobs/SendDelivery` | fait |
| Éléments à traiter résolus pour tous | `ResolveActionItem` | fait |
| Moments regroupé et résumé (mise de côté) | `Notify` | fait |
| Envoi du résumé du soir, escalade, heures calmes, push PWA | — | prochaine PR |
| Cloche, page des notifications, « Mes notifications » (canaux, couper, heures calmes) | `PersonalPreferences`, `UpdateQuietHours` | fait |
| Écran des règles (organisation, succursale) : qui, comment, quand, activation | `RuleOverview` + `UpdateRule`, permissions `notifications.manage_rules` / `manage_branch_rules` | fait |
