# Interfaces

Validé le 9 décembre 2026 (étude nogymv2, point 7). Design system : Archivo, thème clair pour
la gestion, thème nuit pour le site public, marque en 5 jetons (`brand`, `brand-strong`,
`brand-ink`, `brand-soft`, `hot`).

## Six principes

1. **Un écran = une tâche.** La caisse vend, l'accès scanne. Au plus 8 entrées de menu, chaque
   rôle ne voit que les siennes.
2. **Accueil par rôle.** Caissier : caisse ouverte, file du jour, scan. Gérant : journée du club,
   éléments à traiter, écarts. Propriétaire : soldes et chiffre par succursale, tendances.
3. **Trois tailles.** Téléphone (propriétaire, client : action principale en bas), tablette
   (accueil, borne : grandes cibles, scan plein écran), écran large (gestion : tableaux denses,
   filtres latéraux). Les composants s'adaptent par container queries.
4. **Réponse immédiate.** Recherche dès 2 caractères, actions sans rechargement, état
   « enregistré » visible, annulation 5 s sur les actions courantes, scan hors ligne.
5. **Chiffres lisibles.** Montants alignés à droite en chiffres tabulaires, une seule couleur
   d'alerte par écran, filtres enregistrables, export en un clic.
6. **Accessibilité et langues.** Contraste AA sur la couleur de marque, caisse entièrement au
   clavier, libellés qui tiennent en allemand, police de repli pour le chinois.

## Coquille de gestion (module 0, 13 déc. 2026)

Direction visuelle retenue : **A « Atelier »**, clair et calme, menu noir. Maquettes cliquables :
canevas « NOGYM module 0 ».

- **Menu principal : au plus 7 entrées par rôle.** Chaque module déclare ses entrées dans le
  registre `App\Support\Navigation\Navigation` (clé, libellé, route, icône, capacités, ordre,
  compteur facultatif). Un test vérifie le plafond pour chaque rôle.
- **Réglages à part.** Les réglages (organisation, site, paiement en ligne, règles de
  notification…) ne sont pas dans le menu : une seule entrée « Réglages » mène à une page qui ne
  montre que ce que la personne a le droit de régler. L'accueil, la caisse et les coachs n'y ont
  pas accès.
- **Qui et où, toujours visibles.** En bas du menu : la personne connectée et son rôle. En haut :
  la succursale, le jour et l'heure sur place.
- **Chaque clic répond.** Tout ce qui se presse a un retour immédiat (`ng-press` : léger
  enfoncement) ; l'entrée active porte le trait incliné de la marque.
- **Téléphone et tablette** : le menu devient un tiroir (bouton en haut à gauche, Échap ou un
  toucher sur le voile pour le fermer).

## Connexion de l'équipe (module 0, 13 déc. 2026)

- **Deux moitiés** : à gauche la vitrine de l'entreprise (image « Page de connexion » et citation,
  réglées dans le Studio du site ; sans image, un fond sombre et le trait de la marque), à droite
  le formulaire. Sur téléphone, la vitrine devient un bandeau en haut.
- **Accueil qui parle** : nom de l'entreprise (et de la succursale s'il n'y en a qu'une),
  « Bonjour » ou « Bonsoir » selon l'heure sur place.
- **Langue** au choix en haut à droite (les 5 langues), sinon celle du navigateur.
- **Code par e-mail** pour la direction et les gérants sur un nouvel appareil (ADR 0005) : six
  cases, collage accepté, validation dès le 6e chiffre, « Faire confiance à cet appareil
  30 jours » cochée par défaut. Erreurs dites en clair, avec le nombre d'essais restants.
- **Retour immédiat** : bouton « Connexion… » avec indicateur pendant la vérification.

## Poste d'accueil partagé (module 0, 13 déc. 2026)

- **On touche son nom, on tape son code** (ADR 0006) : tuiles avec initiales et prénom, la
  dernière personne en premier ; pavé numérique de grande taille pour la tablette, clavier
  accepté sur ordinateur ; « Ouvrir » s'active dès 4 chiffres.
- **L'écran dit où l'on est** : heure en grand, date, « Verrouillé à … », nom du poste.
- **Erreur visible tout de suite** : le pavé tremble, le message dit le nombre d'essais restants
  ou le temps de blocage.
- **Un poste se voit** : pastille « Poste partagé · nom » en haut, bouton « Verrouiller le
  poste » toujours à portée ; le menu ne garde que l'accueil et la caisse.
- **Mon compte** : chacun choisit ou change son code en trois cases ; une nouvelle personne y
  arrive dès son invitation acceptée.
- **Postes d'accueil** (réglages) : les admins déclarent ou retirent un poste ; les gérants
  débloquent une personne ou effacent un code oublié.

## Accueils par métier (module 0, 13 déc. 2026)

Chaque personne arrive sur l'accueil de son métier (ADR 0007). Les blocs viennent des modules
et s'ajoutent sans toucher aux autres : l'accès apportera « En salle », la caisse le fond de
caisse, etc.

- **Comptoir** (accueil, caisse, et tout le monde sur un poste partagé) : recherche d'un client
  en grand, « Nouvelle vente » et « Nouveau client », « À faire aujourd'hui » (commandes en
  ligne à activer, abonnements qui finissent aujourd'hui), les dernières ventes du jour, « Ma
  journée » (mes ventes, ce que j'ai encaissé) et « À relancer ».
- **Gérant** : la journée du club comparée à un même jour habituel, à la même heure (moyenne du
  même jour des 4 semaines passées, en ne gardant que les semaines qui ont eu de l'activité),
  l'encaissé par heure face au jour habituel, « À décider », « À faire », « À relancer » et le
  point du jour prêt à copier ou à envoyer dans WhatsApp.
- **Propriétaire et direction** : une carte par club (encaissé, ventes, nouveaux clients,
  abonnés, choses à faire), le total en tête quand il y a plusieurs clubs, la période au choix
  (aujourd'hui, semaine, mois) et « Voir … » pour ouvrir la journée d'un club ; « Toutes les
  succursales » ramène à la vue d'ensemble. Lisible sur un téléphone de 360 px.
- **Un chiffre est toujours comparé** : pastille verte ou orange avec l'écart en %, et la valeur
  habituelle en clair. Sans historique, on montre le chiffre seul. Le nombre d'abonnés n'est pas
  comparé (c'est un stock, pas un flux).
- **Relances** (`/admin/relances`) : aujourd'hui, les 7 prochains jours, ou finis depuis 7
  jours sans renouvellement ; un geste par ligne : WhatsApp avec le message prêt (numéro au
  format international), sinon « Copier le message », l'appel, et « Renouveler » qui ouvre la
  vente sur ce client. Un client déjà renouvelé d'avance n'y figure pas, ni une séance à l'unité.
- **Les chiffres se rafraîchissent seuls** toutes les 1 à 2 minutes quand l'onglet est visible.

## Barre de commande (module 0, 14 déc. 2026)

Une seule barre, partout : **Ctrl K** (⌘ K sur Mac et iPad), le champ au centre de l'en-tête,
la loupe sur téléphone, ou le grand champ de l'accueil du comptoir (taper une lettre l'ouvre
avec cette lettre).

- **On y tape ce qu'on a sous les yeux** : un nom, un téléphone, un code client, un numéro de
  vente (« CAL-001282 », « cal 1282 » ou « 1282 » dans le club regardé). Les clients arrivent
  avec leur statut d'accès dans ce club, en une ligne et en couleur : « actif, 12 jours »,
  « actif, dernier jour », « en pause », « abonné à Fidjrossè », « commence le 20 déc. »,
  « expiré le 30 nov. ».
- **Le geste suit le résultat** : « Vendre à Awa » pour le premier client trouvé, « Nouveau
  client « Kofi » » qui ouvre une fiche déjà remplie (le nom, ou le téléphone si l'on a tapé des
  chiffres), puis les actions et les écrans qui correspondent (« relan » → Relances, sans
  accents ni majuscules, chaque mot tapé commence un mot du libellé ou de ses mots-clés).
- **Vide, elle propose** les gestes du métier (Nouvelle vente, Nouveau client, Relances) et les
  écrans du menu.
- **Rien que ce que la personne peut faire** : chaque ligne passe par les permissions ; un coach
  cherche un client mais ne voit pas « Nouvelle vente ».
- **Clavier d'abord** : ↑ ↓ pour choisir, Entrée pour ouvrir, Échap pour fermer ; **Ctrl Maj S**
  nouvelle vente (sur un client trouvé : lui vendre), **Ctrl Maj E** nouveau client (Ctrl Maj N
  est réservé par les navigateurs). **?** montre tous les raccourcis.
- **Les modules s'y déclarent** au démarrage (`CommandRegistry` : gestes, gestes sur un client,
  sources de recherche), comme pour le menu et les accueils ; le statut d'un client passe par le
  contrat `ClientStatuses` que fournit le module des droits d'accès.

## Scan partout (module 0, 14 déc. 2026)

Une carte passée à la **douchette** est reconnue sur tous les écrans : pas besoin de cliquer
dans un champ. Le bouton orange **Scanner** de l'en-tête ouvre la **caméra** (code-barres ou
QR code), avec la saisie du code à la main en secours. Choix techniques : ADR 0008.

- **La fiche arrive en moins d'une seconde** :
  - le verdict en couleur, avec un son différent selon le cas (deux notes claires, ou deux notes
    graves) ;
  - le client (sa photo, ou « Sans photo » en orange), son code et sa formule ;
  - les jours restants, la fin, et depuis quand il est client.
- **Un refus dit pourquoi** : « expiré depuis 3 jours », « en pause jusqu'au 17 déc. », « abonné à
  Fidjrossè », « commence le 20 déc. », « aucun abonnement ».
- **Un geste d'un clic** :
  - « Renouveler · 17 500 FCFA » ouvre la caisse sur le client et la même formule, au prix du
    club ;
  - puis « Ouvrir la fiche » et « Vendre ».
- **Code inconnu** : « Chercher » ouvre la barre de commande sur ce code, et « Créer le client »
  ouvre une fiche vide.
- **Au comptoir**, la fiche reste posée en haut de l'accueil, avec les deux scans d'avant
  au-dessus (« il y a 12 s »). **Ailleurs**, elle flotte en haut à droite, ou en bas sur
  téléphone, sans bloquer l'écran.
- **Rien n'est enregistré** pour l'instant : les passages arriveront avec le module Accès.

## Application installable (module 0, 14 déc. 2026)

L'équipe peut installer NOGYM sur son téléphone, sa tablette ou le poste d'accueil : une icône
sur l'écran d'accueil et une fenêtre sans barre d'adresse. Choix techniques : ADR 0009.

- **« Installer l'application »** apparaît en bas du menu seulement quand c'est possible. Sur
  iPhone et iPad, le bouton montre le geste : « Touchez Partager puis Sur l'écran d'accueil ».
- **Le nom, l'icône et les couleurs** viennent de la marque réglée dans l'app : le logo
  téléversé, sinon le trait de la marque sur sa couleur.
- **Sans réseau**, une page claire « Pas de connexion » remplace l'erreur du navigateur, puis
  la page revient seule au retour du réseau.
- **Rien de privé n'est gardé sur l'appareil** : seules les feuilles de style et les scripts
  sont en cache.
- **L'application des clients** viendra avec l'espace client.

## Inscription express et photo au poste (module 1, 14 déc. 2026)

Créer un client prend moins d'une minute, photo comprise. Seuls le nom et le téléphone sont
obligatoires ; le reste se complète « plus tard, si le client a le temps ».

- **Une seule page** : prénom, nom, téléphone, puis des pastilles « + E-mail », « + Date de
  naissance », « + Contact d'urgence », « + Parrain », « + Comment nous a-t-il connus ? » qui
  ouvrent chacune leur champ. Deux boutons : « Créer seulement » et « Créer et vendre » (la caisse
  s'ouvre sur le nouveau client).
- **Le téléphone se tape comme on le dit** : l'indicatif du pays (réglage
  `clients.phone_prefix`, vide par défaut) est ajouté seul, et la page montre « Enregistré comme
  +229 01 97 00 00 01 ».
- **Pas de doublon par mégarde** : dès que le numéro, l'e-mail ou le nom avec la date de naissance
  ressemble à une fiche existante, un bandeau la montre avec sa photo, son code et son ancienneté :
  « Ouvrir sa fiche » ou « Ce n'est pas la même personne ». La création attend une réponse.
- **La photo au poste, en trois temps** : *Prendre* (webcam du poste, ovale de cadrage, lumière et
  netteté mesurées en direct, barre d'espace pour déclencher), *Vérifier* (« un peu sombre » ou
  « floue » avec « Reprendre » mis en avant, mais « Garder quand même » possible), *Recadrer*
  (glisser, zoom, flèches du clavier, aperçu carte et liste). « Importer un fichier » suit les
  mêmes étapes. Le bouton principal de chaque étape a le focus : Espace, puis Entrée, puis Entrée.
- **Une photo légère et privée** : 400 × 400 px en JPEG (environ 50 Ko), refaite par le serveur,
  rangée sur le disque privé sous un nom imprévisible et servie seulement à l'équipe connectée.
- **Sans photo, ça se voit** : au scan, un cadre orange « Sans photo » remplace le visage, pour
  que l'accueil pense à la prendre. La fiche garde un bouton appareil photo pour la changer ou la
  retirer.

## Photo avec le téléphone d'un collègue (module 1, 14 déc. 2026)

Quand la webcam du poste est trop loin, un collègue prend la photo avec son téléphone et elle
arrive toute seule à l'accueil. Choix techniques : ADR 0010.

- **Au poste**, l'onglet « Téléphone d'un collègue » de la fenêtre photo montre un QR code, le
  temps qui reste (« Valable encore 9 min 41 s · une seule photo ») et le prénom du client. Trois
  étapes rappellent le geste : ouvrir l'appareil photo, viser le code, prendre la photo.
- **Sur le téléphone**, sans compte : le prénom et l'initiale du client, qui a demandé la photo,
  la caméra arrière en direct avec l'ovale et la lumière mesurée, un gros déclencheur, puis
  « Envoyer à l'accueil » ou « Reprendre ». À la fin : « Envoyée. Rien n'est gardé sur ce
  téléphone. Ce lien est maintenant éteint. »
- **La photo arrive à l'étape « Vérifier »** du poste, avec l'étiquette « Photo du téléphone »,
  puis se recadre comme une photo de webcam.
- **Un lien ne sert qu'une fois et 10 minutes** : après, le téléphone affiche « Ce lien a
  expiré » et le poste propose « Nouveau code » en un clic.

## Pré-inscription par QR code (module 1, 14 déc. 2026)

Une affiche à QR code dans le club : le client remplit sa fiche et prend son selfie sur son
téléphone, avant ou pendant la file. À l'accueil, il ne reste qu'à scanner et encaisser.

- **Sur le téléphone** (`/inscription/{club}`, sans compte, en « tu ») : prénom, nom, téléphone
  WhatsApp, naissance facultative, ce que le club fait des données (repliable), accord pour les
  offres WhatsApp (case non cochée). Puis le selfie (caméra avant, avis sur la lumière), qu'on
  peut laisser « Plus tard, à l'accueil ». Fin : un code `PRE-XXXXXX` en QR, valable 7 jours,
  et « Garder ce code dans WhatsApp ». Le même numéro reprend la même pré-inscription.
- **À l'accueil** : le scan du code montre « Pré-inscription en ligne » avec le selfie et
  « Reprendre l'inscription ». « Nouveau client » liste les personnes en attente (un clic
  remplit la fiche) et repère un numéro tapé déjà pré-inscrit. La reprise garde le selfie
  comme photo (« Retirer » l'écarte), puis la pré-inscription est effacée.
- **Réglages › Pré-inscription** (direction seulement) : ouvrir ou fermer la page par
  succursale, le lien à copier, le QR code, l'affiche A4 à imprimer, le nombre en attente.
- **Données** : une pré-inscription jamais reprise est effacée au bout de 7 jours, selfie
  compris (tâche horaire). Anti-robots : champ piège et 5 essais par appareil et 10 minutes.

## Conventions et étiquettes (module 1, 14 déc. 2026)

Une convention est un partenaire (ministère, entreprise, école, association) dont les membres
portent un badge. Elle remplace l'habitude d'ajouter « (MJ) » au nom de famille et la carte
« spéciale » détournée.

- **Réglages › Conventions et étiquettes** (direction seulement, permission `clients.configure` ;
  le gérant ne l'a pas) : on part d'un type de partenaire, qui propose une couleur et le
  matricule. Nom, abréviation (12 caractères), couleur parmi 8 lisibles sur fond clair ou une
  autre, matricule demandé ou non. L'aperçu montre les deux badges pendant la saisie. Rien ne
  s'efface : « Terminer » masque le badge au scan et garde les fiches ; « Reprendre » le remet.
- **Reprise de l'existant** : si des fiches portent « (MJ) » dans le prénom ou le nom, l'écran
  le dit et « Les rattacher et nettoyer le nom » les rattache d'un geste. Une fiche déjà dans
  une autre convention n'est pas touchée.
- **Étiquettes** : une liste courte et fermée (suggestions : Étudiant, Coaching perso, Matin,
  Soir, Cours collectifs). L'accueil choisit, sans en inventer. Une étiquette retirée reste sur
  les fiches qui l'ont.
- **Où le badge s'affiche** : nom complet au scan et sur la fiche, abréviation dans la liste
  (et sur la carte, PR 8). Bouclier et contour à la couleur de la convention, texte à l'encre.
- **Inscription et fiche** : « Convention » et « Étiquettes » rejoignent « Plus tard, si le
  client a le temps » ; sur la fiche, un panneau enregistre à chaque toucher. Le coach voit
  sans pouvoir changer.

## Liste des clients à filtres (module 1, 14 déc. 2026)

La liste sert à agir, pas seulement à chercher : un toucher pour un groupe, un geste par ligne.

- **Filtres en un toucher**, avec leur nombre : Tous, Actifs, Expirent sous 7 jours, À relancer
  (fini depuis 30 jours au plus), En pause, Pré-inscrits, Sans photo, une puce par convention et
  par étiquette, Archivées. Un filtre vide n'est pas proposé. Les groupes viennent du droit
  d'accès dans la succursale regardée (contrat `ClientSegments`), calculés à la lecture.
- **Une ligne** : photo (ou initiales en pointillé orange et « Sans photo »), nom, code, téléphone
  et badge de convention ; la formule en pastille (« Expire dans 3 j », « Expiré depuis 16 j »,
  « En pause · 29 déc. », « Sans formule ») avec son nom ; depuis quand, et la succursale s'il y
  en a plusieurs. « Expirent bientôt » va du plus proche au plus lointain, « À relancer » du plus
  récent au plus ancien ; sinon, plus récents ou nom.
- **Gestes de ligne** : « Renouveler » (caisse avec le client et la formule) quand ça finit ou
  vient de finir ; l'icône WhatsApp pour relancer, message prêt ; « Finir l'inscription » pour
  une pré-inscription (en tête de « Tous », puis dans son filtre).
- **Sélection** (accueil, caisse, gérant) : cases à cocher, barre noire en bas. « Message
  WhatsApp » écrit le message une fois, `{prénom}` remplacé pour chacun, puis un bouton par
  client ouvre WhatsApp (50 au plus, coché une fois ouvert). « Étiquette » pose ou retire une
  étiquette sur toute la sélection. Le coach voit la liste sans cases ni gestes.
- **Plus tard** : « Dernier passage » avec le module Accès ; « Imprimer les cartes » avec les
  cartes de membre (PR 8).

## Fiche client sur une page (module 1, 14 déc. 2026)

Remplace les 9 onglets de nogymv2 : tout ce qu'il faut pour parler au client tient sur un écran.

- **En-tête** : photo (ou initiales en pointillé orange), nom, code, « client depuis », badge de
  convention et étiquettes ; la formule en pastille avec sa date de fin ; un seul geste principal,
  « Renouveler » (caisse avec le client et la formule) ou « Vendre », plus « Autre vente ». Le
  menu ⋯ garde le reste : modifier, photo, « C'est un doublon », archiver.
- **Bandeaux** sous l'en-tête, posés par les modules (registre `ClientAlerts`, contrat
  `AlertSource`, chacun avec sa permission) : « Reste à payer : 5 000 F CFA » (ventes non soldées,
  toutes succursales, une ligne par devise) avec « Encaisser » quand la vente est de la
  succursale regardée. Le coach ne voit aucun montant.
- **À savoir** : jusqu'à 3 notes épinglées, plus les rappels datés arrivés à leur jour (dans le
  fuseau de la succursale), en bandeau orange sous l'en-tête (dans nogymv2, les notes épinglées
  n'apparaissaient que dans leur onglet). Les mêmes notes s'affichent **au scan** et **à la
  caisse**. L'accueil et au-dessus épinglent ou retirent ; une 4ᵉ est refusée. Un rappel quitte le
  bandeau par « Fait » (signé, il reste dans le journal).
- **Pour qui** : chaque note est pour toute l'équipe, pour les coachs (blessure, programme :
  permission `clients.coach_notes`, coach et gérant) ou pour la direction (litige : gérant et
  au-dessus, seuls à pouvoir en écrire). L'auteur lit toujours ses notes. Pas de dossier
  médical.
- **Formule en cours** : la formule active (ou en pause, ou déjà payée pour la suite), sa
  période, une barre « 27 jours sur 30 » (orange la dernière semaine), pause et annulation ;
  « Aucune formule déjà payée pour la suite » quand rien ne suit ; les formules passées se
  déplient.
- **Journal** : notes de l'équipe, abonnement (ouvert, pause, reprise, annulation), ventes et
  remboursements, vie de la fiche (création, photo, doublon fusionné, archivage), du plus récent
  au plus ancien, groupés par jour, filtrables d'un toucher. Chaque module y écrit par le
  registre `ClientJournal` (contrat `JournalSource`) ; le filtre n'apparaît que si la personne a
  le droit de lire la source (le coach ne voit pas les ventes). Toute l'équipe écrit une note, le
  coach aussi ; l'auteur peut la retirer le jour même, ensuite seul un gérant.
- **Contact** à droite (sous la formule sur téléphone) : appeler, WhatsApp, e-mail, naissance et
  âge, personne à prévenir, parrain et filleuls, provenance. Un champ vide propose « Ajouter ».
  Le coach voit « Joindre le client » avec les boutons Appeler et WhatsApp, la personne à
  prévenir, mais ni le numéro écrit, ni l'e-mail, ni le parrain, ni les ventes.
- **Modifier** s'ouvre dans une fenêtre ; Entrée enregistre. L'ancien champ « notes internes »
  devient une note « à savoir » (migration), et une remarque saisie à l'inscription devient la
  première note du journal.
- **Plus tard** : passages (module Accès).

## Documents à date d'expiration (module 1, 14 déc. 2026)

Dans nogymv2, les pièces jointes dormaient dans un onglet et personne ne voyait une carte
étudiant expirée. Ici, la pièce prévient elle-même.

- **Bloc « Documents »** dans la colonne de droite de la fiche : carte étudiant, pièce
  d'identité, carte professionnelle, certificat médical, contrat, ou « Autre » (nom libre
  obligatoire). Chaque ligne : icône du type, nom, pastille d'état puis précision (« UAC »,
  « jusqu'au 30 juin 2027 »). Les plus urgentes d'abord : expirée, expire dans 30 jours, valide,
  sans date. L'état se calcule à partir de la date, dans le fuseau de la succursale (rien n'est
  stocké, aucune tâche planifiée).
- **Ajouter** ouvre une fenêtre : « Prendre en photo » (caméra arrière sur téléphone, webcam avec
  un cadre de carte au poste) ou « Importer un fichier » (JPEG, PNG, WebP ou PDF, 10 Mo au plus,
  aussi par glisser-déposer au poste). Les photos sont réduites à 2 000 px dans le navigateur puis
  réencodées en JPEG côté serveur ; un PDF reste tel quel. Puis le type d'un toucher, une
  précision facultative et la date d'expiration (indice propre à la carte étudiant).
- **Prévenir** : quand la dernière pièce d'un type a expiré ou expire dans 7 jours, un bandeau
  rouge ou orange s'affiche sous l'en-tête de la fiche avec « Remplacer » (qui ouvre directement
  la fenêtre de remplacement), une ligne rouge s'affiche **au scan** et **à la caisse**. Une
  carte étudiant expirée y rappelle le tarif étudiant. Une nouvelle carte déjà déposée fait taire
  l'ancienne.
- **Remplacer, Corriger, Retirer** dans le menu ⋯ de chaque ligne. Remplacer retire l'ancienne
  pièce et efface son fichier ; Retirer demande une confirmation. Le journal garde « Document
  ajouté » et « Document retiré » avec l'auteur, mais jamais le fichier.
- **Vie privée** : fichiers sur le disque privé, à un chemin aléatoire ; servis seulement à
  l'équipe qui gère les clients (accueil et au-dessus), sans cache, dans un bac à sable (CSP
  `sandbox`). Une adresse ouverte sans être connecté renvoie à la connexion ; le coach ne voit ni
  le bloc, ni les alertes, ni les fichiers. Une fusion de doublons déplace les documents.
- **Lecture** : une image s'ouvre en grand sur la fiche, un PDF dans un nouvel onglet.

## Cartes de membre (module 1, 14 déc. 2026)

Dans nogymv2, la carte se générait en PDF avec la photo désactivée par défaut, sans savoir
laquelle avait déjà été imprimée. Ici, la carte se prépare à l'écran et se souvient.

- **Format carte bancaire** (85,6 × 54 mm) sur fond clair : bandeau aux couleurs du club (ou de
  la convention, une couleur par convention), logo, photo affichée par défaut, nom, code,
  « Membre depuis », code-barres Code 128 dessiné côté serveur au millimètre. Au verso : QR de
  la carte sur téléphone, consignes et contact du club. Le texte du bandeau prend
  automatiquement l'encre lisible (noir ou blanc, seuil WCAG).
- **Bloc « Carte de membre »** dans la colonne de droite de la fiche, sous Documents : aperçu,
  modèle (club ou convention), dernière remise (« Pas encore imprimée ni envoyée » en orange,
  « Imprimée le 14 déc. 2026 (planche A4) »), boutons Imprimer et WhatsApp.
- **Page des cartes** (`/admin/clients/cartes`), depuis la fiche ou l'action groupée
  « Cartes » de la liste (50 clients au plus) : format « Imprimante à cartes » ou « Planche A4
  ×10 », photo et verso d'un interrupteur, aperçu fidèle. Sur planche, on choisit
  l'emplacement de départ et les cases déjà découpées sont hachurées ; la page propose d'abord
  le format utilisé la dernière fois dans la succursale et reprend après la dernière case
  imprimée.
- **Impression** par le navigateur sur une page autonome (`@page` A4 ou 85,6 × 54 mm, marges
  nulles), qui attend QR, images et polices puis ouvre la fenêtre d'impression ; « Enregistrer
  au format PDF » y donne le PDF. Les versos d'une planche sont en miroir pour le recto verso
  bord long. Aucune bibliothèque PDF ajoutée.
- **Carte sur téléphone** : lien `/carte/{jeton}` envoyé par WhatsApp (un clic pour un client,
  une liste cochée pour plusieurs). Page publique sans photo, non indexée, avec QR et code-barres
  en grand ; le jeton (26 caractères) ne révèle rien et suit une fusion de doublons. Le scan
  reconnaît le code de la carte comme l'adresse de ce QR.
- **Mémoire** : chaque impression et chaque envoi est noté (format, case de planche, auteur) et
  apparaît au journal de la fiche ; une fusion déplace ces remises. Réservé à qui gère les
  clients (accueil et au-dessus) ; le coach ne voit ni le bloc ni la page.
- Les anciens codes nogymv2 à 13 chiffres sont reconnus au scan depuis l'import (voir ci-dessous).

## Import de clients (module 1, 14 déc. 2026)

nogymv2 n'avait aucun import : chaque client se ressaisissait à la main. Ici, un fichier Excel ou
CSV suffit, et rien n'est créé avant d'avoir vu ce qui va se passer (ADR 0011).

- **Réservé à la direction** (propriétaire, direction) : Réglages › Importer des clients, et un
  bouton « Importer » sur la liste des clients. Le gérant et l'accueil ne voient ni la page, ni le
  modèle, ni les rapports.
- **Le fichier** : on le dépose (ou on le choisit), avec la succursale des lignes qui n'en disent
  rien. Un modèle à remplir se télécharge dans la langue de l'utilisateur ; ses en-têtes sont
  reconnus dans les cinq langues, comme les en-têtes de nogymv2 (« Nom et prénoms », « Code
  carte », « Salle », « Observations »…). Une ligne de titre au-dessus des en-têtes ne gêne pas.
- **La vérification**, tout de suite : quatre tuiles (Prêtes, Déjà dans NOGYM, À corriger, Avec
  remarque) qui filtrent le tableau des lignes, un panneau « Colonnes du fichier » pour corriger
  une colonne mal reconnue (trois exemples de valeurs par colonne), et le choix pour les fiches
  déjà là : les laisser, ou compléter seulement leurs champs vides (naissance, e-mail, ancien
  code…), sans rien écraser.
- **Ce qui est lu comme on le tape** : dates « 04/03/1995 », « 1995-03-04 », « 4 mars 1995 » ou
  date Excel ; genre « F », « Féminin », « Homme » ; nom complet « DOSSOU Awa » (majuscules = nom de
  famille) ; plusieurs numéros dans une case (le premier valable est gardé) ; indicatif du club
  ajouté aux numéros locaux ; convention par nom ou badge ; étiquettes séparées par des virgules ;
  date d'inscription reprise comme « Membre depuis ».
- **À corriger** : sans prénom ou nom, sans téléphone ni e-mail, ou la même personne deux fois dans
  le fichier. Une valeur illisible (e-mail, date) est seulement écartée : la ligne reste prête,
  avec une remarque.
- **Doublons** : même ancien code, ou mêmes nom et naissance, ou même téléphone ou e-mail avec le
  même nom. Un numéro partagé par une famille (autre nom) donne une fiche à part, avec une remarque.
- **L'import** avance par paquets avec une barre de progression ; un onglet fermé ou une coupure se
  reprend (« Reprendre » ou « Arrêter là »). À la fin : fiches créées, complétées, lignes écartées,
  et un **rapport Excel** des lignes écartées ou avec remarque (raison, fiche, valeurs d'origine).
- **Photos en lot** : on choisit les photos d'un dossier, chacune nommée par le code du client,
  nouveau ou ancien (« 2004513687214.jpg ») ; elles sont réduites dans le navigateur, posées sur
  la bonne fiche, sans écraser une photo existante sauf demande. Les fichiers sans fiche sont
  listés.
- **Ancien code** : gardé sur la fiche ; la recherche, Ctrl+K et le scan retrouvent le client avec
  le code de son ancienne carte nogymv2.
- **Reprise de nogymv2** : exporter les clients en Excel, puis les photos nommées par code. Les
  pièces jointes (CNI, certificats) seront reprises avec la bascule réelle.

## Accords datés, dossier complet, export et effacement (module 1, 14 déc. 2026)

nogymv2 notait l'accord WhatsApp une fois, sans date ni historique, et n'avait ni export ni copie
des données pour le client.

- **Accords** (bloc de la fiche, accueil et au-dessus ; pas le coach) : offres sur WhatsApp, par
  SMS, par e-mail, et photo sur la carte. Un toucher sur l'interrupteur note la réponse du client,
  datée et signée (« Oui depuis le 14 déc. 2026 · Aïcha »). Rien n'est coché d'avance pour les
  offres (« Pas encore demandé ») ; la photo sur la carte est acceptée tant que le client ne l'a
  pas refusée. L'historique garde chaque changement (ajout seul) ; la case cochée à la
  pré-inscription devient la première ligne, datée du jour où le client l'a cochée.
- **La carte suit** : photo refusée = carte imprimée sans photo (la photo reste sur la fiche pour
  l'accueil). Le journal de la fiche montre « Accord donné / retiré ».
- **Dossier complet** (direction ; menu « … » de la fiche, fiche archivée comprise) : une page A4
  à imprimer ou enregistrer en PDF pour la remettre au client : identité et coordonnées, accords et
  leur historique, toutes les notes de l'équipe (même réservées aux coachs ou supprimées), pièces
  jointes (même retirées), et tout l'historique (ventes, abonnements, cartes). Les fichiers des
  pièces se remettent à part, sur demande.
- **Export de la liste** (direction) : le bouton « Exporter » de la liste donne un classeur Excel
  de la liste affichée (filtre, recherche, tri). Les colonnes portent les noms du modèle d'import :
  le fichier se réimporte tel quel, le code NOGYM devenant l'ancien code. Dates AAAA-MM-JJ, formule
  en cours, photo oui/non et les quatre accords. Envoyé par formulaire : la recherche ne passe pas
  dans l'adresse. Rien à exporter sur le filtre « Pré-inscriptions ».
- **Effacement** à la demande du client (direction ; menu « … » de la fiche › « Effacer ses
  données ») : une fenêtre montre ce qui part (nom, coordonnées, naissance, contact d'urgence,
  photo, pièces jointes, notes, carte et ancien code, convention et étiquettes, coordonnées des
  commandes en ligne et de leur paiement, motifs de pause) et ce qui reste (la fiche archivée sous
  son code, ventes et paiements, abonnements passés, accords datés comme preuve). Refusé tant
  qu'un abonnement court ou qu'il reste à payer : la fenêtre dit quoi régler. On confirme en
  tapant le code du client. La fiche devient « Client effacé », avec un bandeau daté et signé ;
  elle ne peut plus être remise en service. **Archiver n'efface rien.**

## Ordre des maquettes

1. Accueil du site public et tunnel d'achat (téléphone).
2. Centre de notifications et réglage d'une règle (téléphone et écran large).
3. Accueil gérant (tablette et écran large).
4. Caisse (tablette).
