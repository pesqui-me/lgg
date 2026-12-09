# Découpage en phases

Principe : **chaque phase se termine par quelque chose qu'on peut utiliser en vrai**, déployé sur
letsgogyms.com dès le merge. On ne commence une phase que
lorsque la précédente est en ligne. `nogymv2` reste en service jusqu'à la bascule de chaque succursale.

Les trois versions du cadrage (V1, V2, V3) regroupent ces phases :

| Version | Phases | Ce que le client voit |
|---|---|---|
| **V1** — site public + paiement en ligne | 0, 1, 2 | Nouveau letsgogyms.com, achat en ligne, vente envoyée dans nogymv2 |
| **V2** — cœur NOGYM pour un club pilote | 3, 4, 5, 6, 7 | Ventes, trésorerie, accès et clients dans NOGYM, club par club |
| **V3** — modules et installation chez d'autres | 8, 9, 10 | Parrainage, biométrie, kit d'installation, licences, Europe |

---

## Phase 0 — Socle (≈ 1 semaine)

But : un squelette propre, testé, déployé automatiquement. Aucune fonction métier.

- Laravel 13, structure `app/Modules`, `app/Support` (voir ARCHITECTURE.md).
- Outils qualité : Pint, Larastan niveau 8, Pest, Rector ; CI GitHub Actions (lint, analyse, tests).
- Déploiement continu : chaque merge sur `main` part sur letsgogyms.com (voir DEPLOYMENT.md).
- Briques transverses : `Money`, `Licence` (lecture seule d'une clé signée), i18n 5 langues,
  journal d'audit, gestion des erreurs, page de santé `/up`.
- Design system de base : jetons Tailwind 4 (couleurs de marque configurables), composants Blade.

**Fini quand** : un commit sur `main` arrive tout seul sur `letsgogyms.com` avec tests verts.

## Phase 1 — Organisation, succursales, personnel (≈ 1 semaine)

- Module `Organization` : organisation (marque, langues, devise, fuseau), succursales, horaires.
- Module `Identity` : comptes du personnel, rôles par succursale (`staff_assignments`),
  permissions `module.action`, 2FA.
- Réglages en cascade et écran Réglages unique (voir SETTINGS.md).
- Module `Notifications` : catalogue, règles par défaut, canaux in-app, e-mail et push,
  centre « à traiter » (voir NOTIFICATIONS.md). Premiers événements : personnel et succursales.
- Design system : jetons Tailwind 4, Archivo auto-hébergée, composants `x-ui.*` (voir UX.md).
- Assistant de première installation (nom, marque, première succursale, premier gérant).

**Fini quand** : on crée Let's Go avec Calavi et Fidjrossè, chacune avec son gérant, et
chaque gérant ne voit que sa succursale.

## Phase 2 — Catalogue, site public et paiement en ligne (V1, ≈ 3 semaines)

- Module `Catalog` : offres, prix par succursale, règles d'accès par défaut.
- Module `Site` : pages publiques (accueil animé, clubs, offres, coachs, contact), « Studio du site ».
- Module `Payments` : adaptateurs FedaPay / KkiaPay (Bénin), interface prête pour Stripe.
- Tunnel d'achat : choix du club → offre → identité → paiement → reçu + QR.
- **Pont vers nogymv2** : après paiement, appel d'une petite API ajoutée à nogymv2 qui crée la
  vente (ou la prévente) avec `registration_source = online`. NOGYM ne gère pas encore la salle.

**Fini quand** : un client paie un abonnement Calavi en ligne et le gérant le voit dans abc.

## Phase 3 — Clients et droits d'accès (≈ 2 semaines)

- Module `Clients` : fiche client unique (un code par client), recherche, fusion de doublons.
- Module `Entitlements` : droit d'accès unique (remplace abonnement + prévente + pause),
  statut calculé, pauses avec quota, annulation motivée.
- Script d'import depuis nogymv2 (clients, droits en cours), testé sur une copie anonymisée.

## Phase 4 — Ventes en salle (≈ 2 semaines)

- Module `Sales` : commande multi-lignes, remises, paiements multiples (espèces, Mobile Money),
  remboursements, reçus PDF traduits.
- Les ventes en ligne de la phase 2 passent désormais par NOGYM (le pont est retiré pour le pilote).

## Phase 5 — Trésorerie (≈ 2 semaines)

- Module `Finance` : comptes, mouvements (5 types), journée de caisse avec comptage et écart
  automatique, catégories, rapports. Écritures en ajout seul.

## Phase 6 — Contrôle d'accès et présences (≈ 2 semaines)

- Module `Access` : points d'accès, identifiants (QR, code-barres, badge), passages, visites,
  écran d'accueil temps réel, affluence pour le site public.

## Phase 7 — Pilote et bascule d'un club (≈ 2 à 3 semaines)

- Import réel du club pilote, double clôture de caisse pendant 2 semaines, formation.
- Bascule, puis seconde succursale. nogymv2 passe en lecture seule pour ce club.

## Phase 8 — Parrainage et espace client complet

- Module `Referral` : un seul programme, une seule règle de récompense, historique clair.
- Espace client : renouvellement, pause en ligne, parrainage, historique.

## Phase 9 — Accès avancé

- Empreinte et visage sur le même identifiant client, adaptateurs matériels, liste
  d'autorisations hors ligne, pointage du personnel, consentement (APDP, RGPD art. 9).

## Phase 10 — Industrialisation

- Kit d'installation (une commande), générateur de licences hors application,
  Stripe et TVA Europe, documentation d'exploitation.

---

## Comment on avance au quotidien

1. Une phase = un jalon GitHub ; chaque fonction = une issue ; chaque issue = une PR courte.
2. Chaque PR mergée sur `main` est en ligne sur letsgogyms.com dans les minutes qui suivent.
3. On regarde ensemble, on ajuste dans la PR suivante.
