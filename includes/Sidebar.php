
<?php
// ============================================
// 1. INITIALISATION
// ============================================

$pageActive = $pageActive ?? 'dashboard';

$prenom = $_SESSION['prenom'] ?? 'Utilisateur';
$nom = $_SESSION['nom'] ?? '';

$nombreAlertesNonLues = 0;

// ============================================
// 2. COMPTER LES ALERTES NON LUES
// ============================================

if (isset($_SESSION['user_id'])) {
    try {
        // Charger la connexion à la base de données
        require_once __DIR__ . '/../config/database.php';

        // Compter les alertes non lues de l'utilisateur connecté
        $requete = $pdo->prepare("
            SELECT COUNT(*)
            FROM user_alerts
            WHERE user_id = :user_id
              AND is_read = 0
        ");

        $requete->execute([
            'user_id' => (int) $_SESSION['user_id']
        ]);

        $nombreAlertesNonLues = (int) $requete->fetchColumn();

    } catch (PDOException $e) {
        // En cas d'erreur, ne pas bloquer l'affichage de la sidebar
        $nombreAlertesNonLues = 0;
    }
}
?>

<aside class="app-sidebar d-flex flex-column p-3">

    <!-- =====================================
         LOGO
    ====================================== -->
    <a href="../DashboardUser/dashboard.php"
       class="sidebar-brand d-flex align-items-center gap-3 text-decoration-none px-2 py-3 mb-4">

        <span class="sidebar-logo d-flex align-items-center justify-content-center">
            <i class="fas fa-wallet"></i>
        </span>

        <span class="d-flex flex-column">
            <strong class="sidebar-brand-title">BudgetApp</strong>
            <small class="sidebar-muted">PERSONAL FINANCE</small>
        </span>
    </a>

    <!-- =====================================
         NAVIGATION
    ====================================== -->

    <nav class="nav flex-column sidebar-nav">

        <!-- MENU PRINCIPAL -->
        <small class="sidebar-section px-2 mb-2">
            MENU PRINCIPAL
        </small>

        <a href="../DashboardUser/dashboard.php"
           class="nav-link sidebar-link <?= $pageActive === 'dashboard' ? 'active' : '' ?>">
            <i class="fas fa-th-large"></i>
            <span>Tableau de bord</span>
        </a>

        <a href="../DashboardUser/transactions.php"
           class="nav-link sidebar-link <?= $pageActive === 'transactions' ? 'active' : '' ?>">
            <i class="fas fa-exchange-alt"></i>
            <span>Transactions</span>
        </a>

        <a href="../DashboardUser/revenus.php"
           class="nav-link sidebar-link <?= $pageActive === 'revenus' ? 'active' : '' ?>">
            <i class="fas fa-arrow-down"></i>
            <span>Mes revenus</span>
        </a>

        <a href="../DashboardUser/depenses.php"
           class="nav-link sidebar-link <?= $pageActive === 'depenses' ? 'active' : '' ?>">
            <i class="fas fa-arrow-up"></i>
            <span>Mes dépenses</span>
        </a>

        <!-- GESTION FINANCIÈRE -->
        <div class="sidebar-divider"></div>

        <small class="sidebar-section px-2 mb-2">
            GESTION FINANCIÈRE
        </small>

        <a href="../DashboardUser/budgets.php"
           class="nav-link sidebar-link <?= $pageActive === 'budgets' ? 'active' : '' ?>">
            <i class="fas fa-wallet"></i>
            <span>Mes budgets</span>
        </a>

        <a href="../DashboardUser/categories.php"
           class="nav-link sidebar-link <?= $pageActive === 'categories' ? 'active' : '' ?>">
            <i class="fas fa-tags"></i>
            <span>Catégories</span>
        </a>

        <a href="../DashboardUser/comptes.php"
           class="nav-link sidebar-link <?= $pageActive === 'comptes' ? 'active' : '' ?>">
            <i class="fas fa-university"></i>
            <span>Mes comptes</span>
        </a>

        <a href="../DashboardUser/recurrences.php"
           class="nav-link sidebar-link <?= $pageActive === 'recurrences' ? 'active' : '' ?>">
            <i class="fas fa-sync-alt"></i>
            <span>Opérations récurrentes</span>
        </a>

        <!-- ÉPARGNE ET DETTES -->
        <div class="sidebar-divider"></div>

        <small class="sidebar-section px-2 mb-2">
            ÉPARGNE ET DETTES
        </small>

        <a href="../DashboardUser/objectifs.php"
           class="nav-link sidebar-link <?= $pageActive === 'objectifs' ? 'active' : '' ?>">
            <i class="fas fa-bullseye"></i>
            <span>Objectifs d'épargne</span>
        </a>

        <a href="../DashboardUser/dettes.php"
           class="nav-link sidebar-link <?= $pageActive === 'dettes' ? 'active' : '' ?>">
            <i class="fas fa-hand-holding-usd"></i>
            <span>Dettes et crédits</span>
        </a>

        <!-- ANALYSE FINANCIÈRE -->
        <div class="sidebar-divider"></div>

        <small class="sidebar-section px-2 mb-2">
            ANALYSE FINANCIÈRE
        </small>

        <a href="../DashboardUser/rapports.php"
           class="nav-link sidebar-link <?= $pageActive === 'rapports' ? 'active' : '' ?>">
            <i class="fas fa-chart-pie"></i>
            <span>Rapports et statistiques</span>
        </a>

        <a href="../DashboardUser/calendrier.php"
           class="nav-link sidebar-link <?= $pageActive === 'calendrier' ? 'active' : '' ?>">
            <i class="fas fa-calendar-alt"></i>
            <span>Calendrier financier</span>
        </a>

        <!-- ALERTES AVEC COMPTEUR -->
        <a href="../DashboardUser/alertes.php"
           class="nav-link sidebar-link <?= $pageActive === 'alertes' ? 'active' : '' ?>">

            <i class="fas fa-bell"></i>

            <span>Alertes</span>

            <?php if ($nombreAlertesNonLues > 0): ?>
                <span class="badge-alertes"
                      aria-label="<?= $nombreAlertesNonLues ?> alertes non lues">
                    <?= $nombreAlertesNonLues > 99
                        ? '99+'
                        : $nombreAlertesNonLues ?>
                </span>
            <?php endif; ?>

        </a>

        <!-- PRÉFÉRENCES -->
        <div class="sidebar-divider"></div>

        <small class="sidebar-section px-2 mb-2">
            PRÉFÉRENCES
        </small>

        <a href="../DashboardUser/parametres.php"
           class="nav-link sidebar-link <?= $pageActive === 'parametres' ? 'active' : '' ?>">
            <i class="fas fa-cog"></i>
            <span>Paramètres</span>
        </a>

    </nav>

    <!-- =====================================
         PROFIL UTILISATEUR
    ====================================== -->

    <div class="sidebar-bottom mt-auto pt-3">

        <div class="sidebar-divider"></div>

        <div class="d-flex align-items-center gap-2 px-2 py-3">

            <div class="sidebar-avatar d-flex align-items-center justify-content-center">
                <?= htmlspecialchars(
                    strtoupper(substr($prenom, 0, 1)),
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>
            </div>

            <div class="flex-grow-1 overflow-hidden">
                <div class="sidebar-user-name text-truncate">
                    <?= htmlspecialchars(
                        trim($prenom . ' ' . $nom),
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>
                </div>

                <small class="sidebar-muted">Compte personnel</small>
            </div>

            <i class="fas fa-ellipsis-h sidebar-more"></i>

        </div>

        <a href="../logout.php"
           class="nav-link sidebar-link sidebar-logout">
            <i class="fas fa-sign-out-alt"></i>
            <span>Déconnexion</span>
        </a>

    </div>

</aside>

<style>
/* =====================================
   SIDEBAR BLANCHE ET MODERNE
===================================== */

.app-sidebar {
    position: fixed;
    top: 16px;
    left: 16px;
    bottom: 16px;

    width: 260px;
    z-index: 1000;

    display: flex;
    flex-direction: column;

    overflow-y: auto;
    overflow-x: hidden;

    background-color: #ffffff;
    border: 1px solid #e9edf2;
    border-radius: 20px;

    color: #344054;

    box-shadow:
        0 12px 40px rgba(16, 24, 40, 0.12),
        0 4px 12px rgba(16, 24, 40, 0.06);
}

/* Logo et marque */
.sidebar-brand {
    border-radius: 12px;
}

.sidebar-brand:hover {
    background-color: #f9fafb;
}

.sidebar-logo {
    width: 44px;
    height: 44px;
    flex-shrink: 0;

    border-radius: 13px;

    background: linear-gradient(135deg, #d9f9eb, #baf2dc);
    color: #139568;

    font-size: 19px;
}

.sidebar-brand-title {
    color: #172033;
    font-size: 19px;
    font-weight: 750;
    letter-spacing: -0.5px;
}

.sidebar-muted {
    color: #98a2b3;
    font-size: 10px;
    letter-spacing: 0.4px;
}

/* Titres des groupes */
.sidebar-section {
    display: block;

    color: #98a2b3;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 1.1px;
}

/* Navigation */
.sidebar-nav {
    gap: 5px;
}

.sidebar-link {
    position: relative;

    display: flex;
    align-items: center;
    gap: 12px;

    padding: 12px 13px !important;
    margin-bottom: 1px;

    border-radius: 10px !important;

    color: #667085;
    font-size: 13px;
    font-weight: 500;

    transition:
        background-color 0.2s ease,
        color 0.2s ease,
        transform 0.2s ease;
}

.sidebar-link i {
    display: inline-flex;
    align-items: center;
    justify-content: center;

    width: 19px;
    flex-shrink: 0;

    color: #98a2b3;
    font-size: 15px;

    transition: color 0.2s ease;
}

/* Survol */
.sidebar-link:hover {
    color: #172033;
    background-color: #f5f7fa;
}

.sidebar-link:hover i {
    color: #475467;
}

/* Page actuellement sélectionnée */
.sidebar-link.active {
    color: #11845b;
    background-color: #eafaf3;
    font-weight: 600;
}

.sidebar-link.active i {
    color: #119568;
}

/* Indicateur vertical du lien actif */
.sidebar-link.active::before {
    content: "";

    position: absolute;
    left: 0;
    top: 25%;
    bottom: 25%;

    width: 3px;
    border-radius: 0 4px 4px 0;

    background-color: #19b77c;
}

/* Badge rouge des alertes non lues */
.badge-alertes {
    display: inline-flex;
    align-items: center;
    justify-content: center;

    min-width: 20px;
    height: 20px;
    padding: 0 6px;
    margin-left: auto;
    flex-shrink: 0;

    border-radius: 999px;

    background-color: #dc3545;
    color: #ffffff;

    font-size: 11px;
    font-weight: 700;
    line-height: 1;
}

/* Séparateurs */
.sidebar-divider {
    height: 1px;
    flex-shrink: 0;

    margin: 13px 8px;

    background-color: #edf0f4;
}

/* Profil utilisateur */
.sidebar-bottom {
    border-top: 0;
}

.sidebar-avatar {
    width: 38px;
    height: 38px;
    flex-shrink: 0;

    border: 1px solid #c9f1df;
    border-radius: 50%;

    background-color: #e5f8ef;
    color: #11845b;

    font-size: 14px;
    font-weight: 700;
}

.sidebar-user-name {
    color: #344054;
    font-size: 12px;
    font-weight: 600;
}

.sidebar-more {
    padding: 5px;
    color: #98a2b3;
    font-size: 13px;
}

/* Déconnexion */
.sidebar-logout {
    margin-top: 3px;
}

.sidebar-logout:hover {
    color: #d92d20;
    background-color: #fff1f0;
}

.sidebar-logout:hover i {
    color: #d92d20;
}

/* Barre de défilement */
.app-sidebar::-webkit-scrollbar {
    width: 4px;
}

.app-sidebar::-webkit-scrollbar-thumb {
    background-color: #e4e7ec;
    border-radius: 10px;
}

.app-sidebar::-webkit-scrollbar-thumb:hover {
    background-color: #cbd5e1;
}

/* Responsive */
@media (max-width: 768px) {
    .app-sidebar {
        top: 10px;
        left: 10px;
        bottom: 10px;
        width: 230px;
        border-radius: 16px;
    }
}
</style>
