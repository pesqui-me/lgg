<?php

declare(strict_types=1);

namespace App\Modules\Identity\Enums;

/**
 * Permissions au format module.action. Chaque module ajoute les siennes au fil des phases.
 */
enum Permission: string
{
    case OrganizationViewBranch = 'organization.view_branch';
    case OrganizationManageBranches = 'organization.manage_branches';
    case OrganizationManageSettings = 'organization.manage_settings';
    case OrganizationManageBranchSettings = 'organization.manage_branch_settings';
    case OrganizationManageLicence = 'organization.manage_licence';
    case IdentityViewStaff = 'identity.view_staff';
    case IdentityManageStaff = 'identity.manage_staff';
    case IdentityManageBranchStaff = 'identity.manage_branch_staff';
    case IdentityManageStations = 'identity.manage_stations';
    case NotificationsManageRules = 'notifications.manage_rules';
    case NotificationsManageBranchRules = 'notifications.manage_branch_rules';
    case CatalogManageOffers = 'catalog.manage_offers';
    /** Voir les offres et leurs prix, sans les changer : le gérant. Les prix sont réglés par la direction. */
    case CatalogView = 'catalog.view';
    case PaymentsManageProviders = 'payments.manage_providers';
    case SiteManage = 'site.manage';
    case SiteViewOrders = 'site.view_orders';
    case ClientsView = 'clients.view';
    case ClientsManage = 'clients.manage';
    case ClientsMerge = 'clients.merge';
    case ClientsConfigure = 'clients.configure';
    /** Importer un fichier de clients et des photos en lot : direction seulement. */
    case ClientsImport = 'clients.import';
    /** Exporter la liste des clients, et le dossier complet d'un client : direction seulement. */
    case ClientsExport = 'clients.export';
    /** Effacer les données personnelles d'un client qui le demande (irréversible) : direction seulement. */
    case ClientsErase = 'clients.erase';
    /** Lire les notes « pour les coachs » (blessure, programme) : coachs, gérant, direction. */
    case ClientsCoachNotes = 'clients.coach_notes';
    case EntitlementsView = 'entitlements.view';
    /** Offrir des jours sur un abonnement, dans la limite du mois fixée par la direction : le gérant. */
    case EntitlementsGift = 'entitlements.gift';
    /** Offrir des jours sans limite et décider des demandes du gérant : direction seule. */
    case EntitlementsGiftAny = 'entitlements.gift_any';
    case EntitlementsPause = 'entitlements.pause';
    /** Bloquer et débloquer l'accès d'un client (badge prêté, comportement, impayé) : gérant et direction. */
    case EntitlementsBlock = 'entitlements.block';
    /** Annuler un abonnement (sans toucher à l'argent) : direction seule. */
    case EntitlementsCancel = 'entitlements.cancel';
    /** Transférer un abonnement à une autre personne ou dans une autre salle : direction seule. */
    case EntitlementsTransfer = 'entitlements.transfer';
    /** Reprendre les abonnements d'un autre logiciel (fichier Excel ou CSV) : direction seule. */
    case EntitlementsImport = 'entitlements.import';
    /** Faire entrer un client (scan, « Entrée ») et annuler une entrée dans les 15 minutes. */
    case EntitlementsEnter = 'entitlements.enter';
    /** Rendre une séance après les 15 minutes, avec un motif. */
    case EntitlementsUndoEntry = 'entitlements.undo_entry';
    /** Pause médicale au-delà des règles (certificat sur la fiche) : gérant et au-dessus. */
    case EntitlementsPauseException = 'entitlements.pause_exception';
    /** Règles des abonnements (pauses…) : direction seule. */
    case EntitlementsManageRules = 'entitlements.manage_rules';
    /** Noter la réponse d'un client relancé (va renouveler, à rappeler, ne renouvelle pas). */
    case EntitlementsFollowUp = 'entitlements.follow_up';
    /** Le point de la semaine (renouvelés, pas renouvelés et pourquoi, gestes de l'équipe) : gérant et direction. */
    case EntitlementsReport = 'entitlements.report';
    case SalesView = 'sales.view';
    case SalesSell = 'sales.sell';
    case SalesDiscount = 'sales.discount';
    case SalesRefund = 'sales.refund';
    /** Offrir une formule en entier : une vente à 0 F (100 % de remise), direction seule. */
    case SalesGive = 'sales.give';
    /**
     * Changer de formule en cours d'abonnement (les jours restants deviennent un avoir) : gérant et
     * direction ; à l'accueil, un gérant le confirme avec son code de poste.
     */
    case SalesChangePlan = 'sales.change_plan';
    /** Réglages › Caisse (reçu, et la suite du module Caisse) : direction seule. */
    case SalesConfigure = 'sales.configure';
    /** Accorder une sortie de caisse au-delà du seuil (code de poste à l'accueil) : gérant et direction. */
    case SalesCashOut = 'sales.cash_out';
    /** Voir les produits et le stock de la salle (prix, coût moyen, alertes) : gérant et direction. */
    case InventoryView = 'inventory.view';
    /** Entrer une livraison en stock, avec son coût : gérant et direction. */
    case InventoryReceive = 'inventory.receive';
    /** Faire l'inventaire (compter, expliquer les écarts) : gérant et direction. */
    case InventoryCount = 'inventory.count';
    /** Le catalogue des produits (fiches, prix, photos, archivage) : direction seule. */
    case InventoryManage = 'inventory.manage';
    /** Voir les comptes de trésorerie de la salle (coffre, Mobile Money, banque) et leur journal : gérant et direction. */
    case FinanceView = 'finance.view';
    /** Créer et régler les comptes, choisir où arrivent les paiements, ranger ce qui est « À ranger » : direction seule. */
    case FinanceConfigure = 'finance.configure';
    /** Déposer l'argent « en main », faire un virement entre comptes, compter le coffre : gérant et direction. */
    case FinanceMove = 'finance.move';
    /** Noter une dépense ou une autre entrée, joindre un justificatif, proposer une catégorie : gérant et direction. */
    case FinanceSpend = 'finance.spend';
    /** Accorder ou valider les dépenses du palier du gérant, dans sa salle : gérant et direction. */
    case FinanceApprove = 'finance.approve';
    /** Voir qui est en salle et le journal des passages (entrées, sorties, refus) : accueil, gérant et direction. */
    case AccessView = 'access.view';
    /** Régler l'accès de chaque salle (sortie au 2e passage, durée « en salle ») : direction seule. */
    case AccessConfigure = 'access.configure';
    /** Laisser entrer un client refusé sans limite, et le confirmer avec son code à l'accueil : gérant et direction. */
    case AccessLetIn = 'access.let_in';

    /**
     * Ce qu'un poste d'accueil partagé permet, quel que soit le rôle de la personne qui l'ouvre
     * (accueil et caisse seulement, jamais les réglages) : décision D2 du module 0.
     *
     * @return list<self>
     */
    public static function station(): array
    {
        return [
            self::OrganizationViewBranch,
            self::SiteViewOrders,
            self::ClientsView,
            self::ClientsManage,
            self::EntitlementsView,
            self::EntitlementsPause,
            self::EntitlementsEnter,
            self::EntitlementsFollowUp,
            self::SalesView,
            self::SalesSell,
            self::SalesDiscount,
            self::SalesRefund,
            self::SalesChangePlan,
            self::SalesCashOut,
            self::AccessView,
        ];
    }
}
