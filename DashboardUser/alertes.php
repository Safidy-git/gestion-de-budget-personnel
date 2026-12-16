
<?php
session_start();

/* =========================================================
1. AUTHENTIFICATION ET CONNEXION
========================================================= */

if (empty($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}
require_once __DIR__ . '/../includes/theme-init.php';

require_once __DIR__ . '/../config/database.php';

$userId = (int) $_SESSION['user_id'];
$pageActive = 'alertes';
$prenom = $_SESSION['prenom'] ?? 'Utilisateur';

/* =========================================================
   2. TOKEN CSRF
========================================================= */

if (empty($_SESSION['csrf_alertes'])) {
    $_SESSION['csrf_alertes'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_alertes'];

/* =========================================================
   3. CRÉATION DE LA TABLE DES ALERTES
========================================================= */

try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_alerts (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            source_event_id INT UNSIGNED NULL,
            title VARCHAR(150) NOT NULL,
            description VARCHAR(500) NOT NULL,
            type ENUM(
                'paiement',
                'dette',
                'budget',
                'revenu',
                'solde',
                'rappel'
            ) NOT NULL DEFAULT 'rappel',
            priority ENUM(
                'urgente',
                'haute',
                'normale',
                'basse'
            ) NOT NULL DEFAULT 'normale',
            alert_date DATE NOT NULL,
            alert_time TIME NOT NULL DEFAULT '09:00:00',
            amount DECIMAL(15,2) NOT NULL DEFAULT 0,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY unique_user_event (user_id, source_event_id),
            INDEX idx_user_alerts (user_id, alert_date, is_read)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
          COLLATE=utf8mb4_unicode_ci
    ");

} catch (PDOException $e) {
    error_log('Création table alertes : ' . $e->getMessage());
    http_response_code(500);
    exit('Impossible de préparer les alertes.');
}

/* =========================================================
   4. FONCTION JSON
========================================================= */

function repondreJson(array $donnees, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');

    echo json_encode(
        $donnees,
        JSON_UNESCAPED_UNICODE
        | JSON_HEX_TAG
        | JSON_HEX_APOS
        | JSON_HEX_QUOT
        | JSON_HEX_AMP
    );

    exit;
}

/* =========================================================
   5. SYNCHRONISER LE CALENDRIER AVEC LES ALERTES
========================================================= */

function synchroniserAlertes(PDO $pdo, int $userId): void
{
    /*
     * Les événements prévus aujourd'hui ou dans le futur
     * deviennent des alertes.
     *
     * Une contrainte UNIQUE évite les doublons.
     * L'état lu/non lu est conservé lors de la synchronisation.
     */

    $stmt = $pdo->prepare("
        SELECT
            id,
            title,
            event_type,
            event_date,
            amount
        FROM calendar_events
        WHERE user_id = :user_id
          AND status = 'prevu'
          AND event_date >= CURDATE()
    ");

    $stmt->execute([':user_id' => $userId]);

    $evenements = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $insertion = $pdo->prepare("
        INSERT INTO user_alerts (
            user_id,
            source_event_id,
            title,
            description,
            type,
            priority,
            alert_date,
            alert_time,
            amount
        ) VALUES (
            :user_id,
            :source_event_id,
            :title,
            :description,
            :type,
            :priority,
            :alert_date,
            '09:00:00',
            :amount
        )
        ON DUPLICATE KEY UPDATE
            title = VALUES(title),
            description = VALUES(description),
            type = VALUES(type),
            priority = VALUES(priority),
            alert_date = VALUES(alert_date),
            amount = VALUES(amount)
    ");

    foreach ($evenements as $evenement) {
        $typeEvenement = $evenement['event_type'];
        $dateEvenement = $evenement['event_date'];

        $joursRestants = (int) floor(
            (strtotime($dateEvenement) - strtotime(date('Y-m-d')))
            / 86400
        );

        if ($joursRestants <= 1) {
            $priorite = 'urgente';
        } elseif ($joursRestants <= 3) {
            $priorite = 'haute';
        } elseif ($joursRestants <= 7) {
            $priorite = 'normale';
        } else {
            $priorite = 'basse';
        }

        switch ($typeEvenement) {
            case 'revenu':
                $type = 'revenu';
                $description = 'Un revenu est prévu. Vérifie sa date de réception.';
                break;

            case 'depense':
                $type = 'budget';
                $description = 'Une dépense est prévue. Vérifie que ton budget est suffisant.';
                break;

            case 'paiement':
                $type = 'paiement';
                $description = 'Un paiement approche. Prépare le montant nécessaire.';
                break;

            default:
                $type = 'rappel';
                $description = 'Un rappel est prévu dans ton calendrier financier.';
                break;
        }

        $insertion->execute([
            ':user_id' => $userId,
            ':source_event_id' => (int) $evenement['id'],
            ':title' => $evenement['title'],
            ':description' => $description,
            ':type' => $type,
            ':priority' => $priorite,
            ':alert_date' => $dateEvenement,
            ':amount' => $evenement['amount']
        ]);
    }
}

/* =========================================================
   6. API : LECTURE ET ACTIONS
========================================================= */

if (isset($_GET['api'])) {
    try {
        $api = $_GET['api'];

        /* Charger les alertes */

        if ($api === 'liste' && $_SERVER['REQUEST_METHOD'] === 'GET') {
            synchroniserAlertes($pdo, $userId);

            $stmt = $pdo->prepare("
                SELECT
                    id,
                    title AS titre,
                    description,
                    type,
                    priority AS priorite,
                    alert_date AS date,
                    TIME_FORMAT(alert_time, '%H:%i') AS heure,
                    is_read AS lue,
                    amount AS montant
                FROM user_alerts
                WHERE user_id = :user_id
                ORDER BY is_read ASC, alert_date ASC, id DESC
            ");

            $stmt->execute([':user_id' => $userId]);

            $alertes = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($alertes as &$alerte) {
                $alerte['id'] = (int) $alerte['id'];
                $alerte['lue'] = (bool) $alerte['lue'];
                $alerte['montant'] = (float) $alerte['montant'];
            }
            unset($alerte);

            repondreJson([
                'success' => true,
                'alertes' => $alertes
            ]);
        }

        /* Toutes les autres actions exigent POST */

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            repondreJson([
                'success' => false,
                'message' => 'Méthode non autorisée.'
            ], 405);
        }

        /* Vérification CSRF */

        $tokenRecu = $_POST['csrf_token'] ?? '';

        if (
            !is_string($tokenRecu)
            || !hash_equals($_SESSION['csrf_alertes'], $tokenRecu)
        ) {
            repondreJson([
                'success' => false,
                'message' => 'Session expirée. Recharge la page.'
            ], 403);
        }

        $action = $_POST['action'] ?? '';

        /* Marquer une alerte comme lue ou non lue */

        if ($action === 'lire') {
            $id = filter_var(
                $_POST['id'] ?? '',
                FILTER_VALIDATE_INT
            );

            if (!$id || $id < 1) {
                repondreJson([
                    'success' => false,
                    'message' => 'Identifiant invalide.'
                ], 422);
            }

            $stmt = $pdo->prepare("
                UPDATE user_alerts
                SET is_read = IF(is_read = 1, 0, 1)
                WHERE id = :id AND user_id = :user_id
            ");

            $stmt->execute([
                ':id' => $id,
                ':user_id' => $userId
            ]);

            if ($stmt->rowCount() === 0) {
                $verification = $pdo->prepare("
                    SELECT id
                    FROM user_alerts
                    WHERE id = :id AND user_id = :user_id
                ");

                $verification->execute([
                    ':id' => $id,
                    ':user_id' => $userId
                ]);

                if (!$verification->fetch()) {
                    repondreJson([
                        'success' => false,
                        'message' => 'Alerte introuvable.'
                    ], 404);
                }
            }

            repondreJson([
                'success' => true,
                'message' => 'Statut de lecture actualisé.'
            ]);
        }

        /* Tout marquer comme lu */

        if ($action === 'tout_lire') {
            $stmt = $pdo->prepare("
                UPDATE user_alerts
                SET is_read = 1
                WHERE user_id = :user_id
            ");

            $stmt->execute([':user_id' => $userId]);

            repondreJson([
                'success' => true,
                'message' => 'Toutes les alertes ont été marquées comme lues.'
            ]);
        }

        /* Supprimer une alerte */

        if ($action === 'supprimer') {
            $id = filter_var(
                $_POST['id'] ?? '',
                FILTER_VALIDATE_INT
            );

            if (!$id || $id < 1) {
                repondreJson([
                    'success' => false,
                    'message' => 'Identifiant invalide.'
                ], 422);
            }

            $stmt = $pdo->prepare("
                DELETE FROM user_alerts
                WHERE id = :id AND user_id = :user_id
            ");

            $stmt->execute([
                ':id' => $id,
                ':user_id' => $userId
            ]);

            if ($stmt->rowCount() === 0) {
                repondreJson([
                    'success' => false,
                    'message' => 'Alerte introuvable ou déjà supprimée.'
                ], 404);
            }

            repondreJson([
                'success' => true,
                'message' => 'Alerte supprimée avec succès.'
            ]);
        }

        repondreJson([
            'success' => false,
            'message' => 'Action inconnue.'
        ], 400);

    } catch (PDOException $e) {
        error_log('API alertes BudgetApp : ' . $e->getMessage());

        repondreJson([
            'success' => false,
            'message' => 'Erreur de base de données. Vérifie la configuration.'
        ], 500);

    } catch (Throwable $e) {
        error_log('Erreur alertes BudgetApp : ' . $e->getMessage());

        repondreJson([
            'success' => false,
            'message' => 'Une erreur inattendue est survenue.'
        ], 500);
    }
}
?>

<!DOCTYPE html>
<html lang="fr" data-theme="<?= htmlspecialchars($themeUtilisateur, ENT_QUOTES, 'UTF-8') ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Alertes | BudgetApp</title>

    <link rel="stylesheet"
          href="../assets/bootstrap-5.0.2-dist/css/bootstrap.min.css">

    <link rel="stylesheet"
          href="../assets/fontawesome/css/all.min.css">

    <link rel="stylesheet"
          href="../assets/css/dashboarduser/alertes.css">
    <link rel="stylesheet" href="../assets/css/theme.css">
    
</head>

<body>

<?php require_once __DIR__ . '/../includes/Sidebar.php'; ?>

<main class="main-content">

    <header class="page-header">
        <div>
            <span class="page-eyebrow">CENTRE DE NOTIFICATIONS</span>
            <h1>Alertes et notifications</h1>
            <p>Retrouve les informations importantes pour gérer ton budget.</p>
        </div>

        <button type="button" class="btn-mark-all" id="marquerToutesLues">
            <i class="fas fa-check-double me-2"></i>
            Tout marquer comme lu
        </button>
    </header>

    <div id="messageAlertes"
         class="alert d-none"
         role="status"
         aria-live="polite"></div>

    <!-- Résumé -->
    <section class="alert-summary">

        <article class="summary-card">
            <div class="summary-icon icon-total">
                <i class="fas fa-bell"></i>
            </div>
            <div>
                <p>Total des alertes</p>
                <h2 id="totalAlertes">0</h2>
            </div>
        </article>

        <article class="summary-card">
            <div class="summary-icon icon-unread">
                <i class="fas fa-envelope"></i>
            </div>
            <div>
                <p>Non lues</p>
                <h2 id="totalNonLues">0</h2>
            </div>
        </article>

        <article class="summary-card">
            <div class="summary-icon icon-urgent">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
            <div>
                <p>Urgentes non lues</p>
                <h2 id="totalUrgentes">0</h2>
            </div>
        </article>

    </section>

    <!-- Filtres -->
    <section class="filter-card">
        <div class="filter-heading">
            <div>
                <h2>Mes alertes</h2>
                <p>Filtre les notifications selon tes besoins.</p>
            </div>

            <button type="button" class="btn-reset" id="reinitialiserFiltres">
                Réinitialiser
            </button>
        </div>

        <div class="filter-controls">
            <div class="search-field">
                <i class="fas fa-search"></i>
                <input type="search"
                       id="rechercheAlerte"
                       placeholder="Rechercher une alerte...">
            </div>

            <select id="filtreType" class="form-select">
                <option value="tous">Tous les types</option>
                <option value="paiement">Paiements</option>
                <option value="dette">Dettes et crédits</option>
                <option value="budget">Budgets</option>
                <option value="revenu">Revenus</option>
                <option value="solde">Solde</option>
                <option value="rappel">Rappels</option>
            </select>

            <select id="filtrePriorite" class="form-select">
                <option value="toutes">Toutes les priorités</option>
                <option value="urgente">Urgente</option>
                <option value="haute">Haute</option>
                <option value="normale">Normale</option>
                <option value="basse">Basse</option>
            </select>

            <select id="filtreStatut" class="form-select">
                <option value="tous">Tous les statuts</option>
                <option value="non-lue">Non lues</option>
                <option value="lue">Lues</option>
            </select>
        </div>
    </section>

    <!-- Liste -->
    <section class="notifications-panel">
        <div class="list-heading">
            <div>
                <h2>Notifications récentes</h2>
                <p id="resultatFiltre">Chargement des alertes...</p>
            </div>
        </div>

        <div id="listeAlertes" class="notification-list"></div>

        <div class="empty-state d-none" id="aucuneAlerte">
            <i class="far fa-bell-slash"></i>
            <h3>Aucune alerte trouvée</h3>
            <p>Essaie de modifier les filtres ou la recherche.</p>
        </div>
    </section>

</main>

<!-- Modal détails -->
<div class="modal fade" id="modalDetails" tabindex="-1"
     aria-labelledby="titreDetails" aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content alert-modal">

            <div class="modal-header">
                <h2 class="modal-title" id="titreDetails">
                    Détails de l'alerte
                </h2>

                <button type="button" class="btn-close"
                        data-bs-dismiss="modal"
                        aria-label="Fermer"></button>
            </div>

            <div class="modal-body">
                <span id="detailType" class="detail-badge"></span>
                <h3 id="detailTitre"></h3>
                <p id="detailDescription"></p>

                <div class="detail-row">
                    <span>Date</span>
                    <strong id="detailDate"></strong>
                </div>

                <div class="detail-row">
                    <span>Heure</span>
                    <strong id="detailHeure"></strong>
                </div>

                <div class="detail-row">
                    <span>Priorité</span>
                    <strong id="detailPriorite"></strong>
                </div>

                <div class="detail-row">
                    <span>Montant associé</span>
                    <strong id="detailMontant"></strong>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-light"
                        data-bs-dismiss="modal">
                    Fermer
                </button>

                <button type="button" class="btn btn-detail-action"
                        id="detailMarquerLu">
                    Marquer comme lu
                </button>
            </div>

        </div>
    </div>
</div>

<script src="../assets/bootstrap-5.0.2-dist/js/bootstrap.bundle.min.js"></script>

<script>
/* =========================================================
   7. CONFIGURATION
========================================================= */

const URL_API = window.location.pathname;
const TOKEN_CSRF = <?= json_encode($csrfToken) ?>;

let alertes = [];
let alerteSelectionnee = null;
let requeteEnCours = false;

const nomsTypes = {
    paiement: 'Paiement',
    dette: 'Dettes et crédits',
    budget: 'Budget',
    revenu: 'Revenu',
    solde: 'Solde',
    rappel: 'Rappel'
};

const iconesTypes = {
    paiement: 'fa-file-invoice-dollar',
    dette: 'fa-hand-holding-usd',
    budget: 'fa-chart-pie',
    revenu: 'fa-arrow-down',
    solde: 'fa-wallet',
    rappel: 'fa-calendar-check'
};

const nomsPriorites = {
    urgente: 'Urgente',
    haute: 'Haute',
    normale: 'Normale',
    basse: 'Basse'
};

const modalDetails = new bootstrap.Modal(
    document.getElementById('modalDetails')
);

/* =========================================================
   8. FONCTIONS UTILITAIRES
========================================================= */

function formatMontant(montant) {
    return new Intl.NumberFormat('fr-FR', {
        maximumFractionDigits: 0
    }).format(Number(montant) || 0) + ' Ar';
}

function formaterDate(dateTexte) {
    const [annee, mois, jour] = dateTexte.split('-').map(Number);

    return new Date(annee, mois - 1, jour).toLocaleDateString('fr-FR', {
        day: 'numeric',
        month: 'long',
        year: 'numeric'
    });
}

function echapperHTML(texte) {
    return String(texte ?? '').replace(/[&<>"']/g, caractere => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;'
    })[caractere]);
}

function afficherMessage(message, type = 'success') {
    const element = document.getElementById('messageAlertes');

    element.className = `alert alert-${type}`;
    element.textContent = message;
    element.classList.remove('d-none');

    window.setTimeout(() => {
        element.classList.add('d-none');
    }, 4000);
}

/* =========================================================
   9. COMMUNICATION AVEC PHP
========================================================= */

async function envoyerAction(action, donnees = {}) {
    const formulaire = new FormData();

    formulaire.append('csrf_token', TOKEN_CSRF);
    formulaire.append('action', action);

    Object.entries(donnees).forEach(([cle, valeur]) => {
        formulaire.append(cle, valeur ?? '');
    });

    const reponse = await fetch(`${URL_API}?api=action`, {
        method: 'POST',
        body: formulaire,
        credentials: 'same-origin',
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        }
    });

    const resultat = await reponse.json();

    if (!reponse.ok || !resultat.success) {
        throw new Error(resultat.message || 'Une erreur est survenue.');
    }

    return resultat;
}

async function chargerAlertes() {
    const conteneur = document.getElementById('listeAlertes');

    try {
        const reponse = await fetch(`${URL_API}?api=liste`, {
            method: 'GET',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                'Accept': 'application/json'
            }
        });

        const resultat = await reponse.json();

        if (!reponse.ok || !resultat.success) {
            throw new Error(
                resultat.message || 'Impossible de charger les alertes.'
            );
        }

        alertes = resultat.alertes.map(alerte => ({
            ...alerte,
            id: Number(alerte.id),
            montant: Number(alerte.montant),
            lue: Boolean(alerte.lue)
        }));

        afficherAlertes();

    } catch (erreur) {
        console.error(erreur);

        conteneur.innerHTML = '';
        document.getElementById('resultatFiltre').textContent =
            'Erreur lors du chargement';

        document.getElementById('aucuneAlerte').classList.remove('d-none');

        afficherMessage(erreur.message, 'danger');
    }
}

/* =========================================================
   10. COMPTEURS
========================================================= */

function actualiserCompteurs() {
    document.getElementById('totalAlertes').textContent = alertes.length;

    document.getElementById('totalNonLues').textContent =
        alertes.filter(a => !a.lue).length;

    document.getElementById('totalUrgentes').textContent =
        alertes.filter(a => a.priorite === 'urgente' && !a.lue).length;
}

/* =========================================================
   11. FILTRES
========================================================= */

function obtenirAlertesFiltrees() {
    const recherche = document.getElementById('rechercheAlerte')
        .value.trim().toLocaleLowerCase('fr');

    const type = document.getElementById('filtreType').value;
    const priorite = document.getElementById('filtrePriorite').value;
    const statut = document.getElementById('filtreStatut').value;

    const ordrePriorite = {
        urgente: 0,
        haute: 1,
        normale: 2,
        basse: 3
    };

    return alertes
        .filter(alerte => {
            const texte = [
                alerte.titre,
                alerte.description,
                nomsTypes[alerte.type] || alerte.type
            ].join(' ').toLocaleLowerCase('fr');

            const correspondRecherche = texte.includes(recherche);
            const correspondType = type === 'tous' || alerte.type === type;

            const correspondPriorite =
                priorite === 'toutes' || alerte.priorite === priorite;

            const correspondStatut =
                statut === 'tous'
                || (statut === 'lue' && alerte.lue)
                || (statut === 'non-lue' && !alerte.lue);

            return correspondRecherche
                && correspondType
                && correspondPriorite
                && correspondStatut;
        })
        .sort((a, b) => {
            if (a.lue !== b.lue) {
                return a.lue ? 1 : -1;
            }

            return ordrePriorite[a.priorite] - ordrePriorite[b.priorite]
                || a.date.localeCompare(b.date);
        });
}

/* =========================================================
   12. AFFICHAGE DES ALERTES
========================================================= */

function afficherAlertes() {
    const conteneur = document.getElementById('listeAlertes');
    const aucuneAlerte = document.getElementById('aucuneAlerte');

    const resultats = obtenirAlertesFiltrees();

    conteneur.innerHTML = '';

    document.getElementById('resultatFiltre').textContent =
        `${resultats.length} alerte(s) affichée(s)`;

    aucuneAlerte.classList.toggle('d-none', resultats.length !== 0);

    resultats.forEach(alerte => {
        const carte = document.createElement('article');

        carte.className =
            `notification-item ${alerte.lue ? 'is-read' : 'is-unread'}`;

        const nomType = nomsTypes[alerte.type] || alerte.type;
        const nomPriorite = nomsPriorites[alerte.priorite] || alerte.priorite;
        const icone = iconesTypes[alerte.type] || 'fa-bell';

        carte.innerHTML = `
            <div class="notification-icon type-${alerte.type}">
                <i class="fas ${icone}"></i>
            </div>

            <div class="notification-content">
                <div class="notification-title-row">
                    <h3>${echapperHTML(alerte.titre)}</h3>
                    ${alerte.lue ? '' : '<span class="unread-dot" title="Non lue"></span>'}
                </div>

                <p>${echapperHTML(alerte.description)}</p>

                <div class="notification-meta">
                    <span>
                        <i class="far fa-calendar me-1"></i>
                        ${formaterDate(alerte.date)}
                    </span>

                    <span class="priority priority-${alerte.priorite}">
                        ${echapperHTML(nomPriorite)}
                    </span>

                    <span class="type-label">
                        ${echapperHTML(nomType)}
                    </span>
                </div>
            </div>

            <div class="notification-right">
                ${alerte.montant > 0
                    ? `<strong class="notification-amount">${formatMontant(alerte.montant)}</strong>`
                    : ''}

                <div class="notification-actions">
                    <button type="button"
                            class="action-btn"
                            data-action="details"
                            data-id="${alerte.id}">
                        Détails
                    </button>

                    <button type="button"
                            class="action-icon"
                            title="${alerte.lue ? 'Marquer comme non lue' : 'Marquer comme lue'}"
                            aria-label="${alerte.lue ? 'Marquer comme non lue' : 'Marquer comme lue'}"
                            data-action="lire"
                            data-id="${alerte.id}">
                        <i class="fas ${alerte.lue ? 'fa-envelope' : 'fa-envelope-open'}"></i>
                    </button>

                    <button type="button"
                            class="action-icon delete-btn"
                            title="Supprimer"
                            aria-label="Supprimer"
                            data-action="supprimer"
                            data-id="${alerte.id}">
                        <i class="fas fa-trash"></i>
                    </button>
                </div>
            </div>
        `;

        conteneur.appendChild(carte);
    });

    actualiserCompteurs();
}

/* =========================================================
   13. DÉTAILS D'UNE ALERTE
========================================================= */

function ouvrirDetails(id) {
    const alerte = alertes.find(a => a.id === id);

    if (!alerte) {
        return;
    }

    alerteSelectionnee = id;

    document.getElementById('detailTitre').textContent = alerte.titre;
    document.getElementById('detailDescription').textContent =
        alerte.description;

    document.getElementById('detailDate').textContent =
        formaterDate(alerte.date);

    document.getElementById('detailHeure').textContent =
        alerte.heure || '09:00';

    document.getElementById('detailPriorite').textContent =
        nomsPriorites[alerte.priorite] || alerte.priorite;

    document.getElementById('detailMontant').textContent =
        alerte.montant > 0
            ? formatMontant(alerte.montant)
            : 'Non applicable';

    const badge = document.getElementById('detailType');

    badge.textContent = nomsTypes[alerte.type] || alerte.type;
    badge.className = `detail-badge type-${alerte.type}`;

    document.getElementById('detailMarquerLu').textContent =
        alerte.lue ? 'Marquer comme non lue' : 'Marquer comme lue';

    modalDetails.show();
}

/* =========================================================
   14. MARQUER COMME LU / NON LU
========================================================= */

async function basculerLecture(id) {
    if (requeteEnCours) {
        return;
    }

    requeteEnCours = true;

    try {
        await envoyerAction('lire', { id });

        const alerte = alertes.find(a => a.id === id);

        if (alerte) {
            alerte.lue = !alerte.lue;
        }

        afficherAlertes();

    } catch (erreur) {
        afficherMessage(erreur.message, 'danger');

    } finally {
        requeteEnCours = false;
    }
}

/* =========================================================
   15. ACTIONS SUR LES ALERTES
========================================================= */

document.addEventListener('click', async event => {
    const bouton = event.target.closest('[data-action]');

    if (!bouton) {
        return;
    }

    const id = Number(bouton.dataset.id);
    const action = bouton.dataset.action;

    const alerte = alertes.find(a => a.id === id);

    if (!alerte) {
        return;
    }

    if (action === 'details') {
        ouvrirDetails(id);
        return;
    }

    if (action === 'lire') {
        await basculerLecture(id);
        return;
    }

    if (action === 'supprimer') {
        if (!confirm('Veux-tu vraiment supprimer cette alerte ?')) {
            return;
        }

        if (requeteEnCours) {
            return;
        }

        requeteEnCours = true;

        try {
            const resultat = await envoyerAction('supprimer', { id });

            alertes = alertes.filter(a => a.id !== id);

            afficherAlertes();
            afficherMessage(resultat.message);

        } catch (erreur) {
            afficherMessage(erreur.message, 'danger');

        } finally {
            requeteEnCours = false;
        }
    }
});

/* =========================================================
   16. ACTION DEPUIS LA FENÊTRE DE DÉTAILS
========================================================= */

document.getElementById('detailMarquerLu').addEventListener(
    'click',
    async () => {
        if (alerteSelectionnee === null) {
            return;
        }

        const id = alerteSelectionnee;

        await basculerLecture(id);

        const alerte = alertes.find(a => a.id === id);

        if (alerte) {
            document.getElementById('detailMarquerLu').textContent =
                alerte.lue ? 'Marquer comme non lue' : 'Marquer comme lue';
        }

        modalDetails.hide();
    }
);

/* =========================================================
   17. MARQUER TOUTES LES ALERTES COMME LUES
========================================================= */

document.getElementById('marquerToutesLues').addEventListener(
    'click',
    async () => {
        if (requeteEnCours) {
            return;
        }

        requeteEnCours = true;

        try {
            const resultat = await envoyerAction('tout_lire');

            alertes.forEach(alerte => {
                alerte.lue = true;
            });

            afficherAlertes();
            afficherMessage(resultat.message);

        } catch (erreur) {
            afficherMessage(erreur.message, 'danger');

        } finally {
            requeteEnCours = false;
        }
    }
);

/* =========================================================
   18. RÉINITIALISER LES FILTRES
========================================================= */

document.getElementById('reinitialiserFiltres').addEventListener(
    'click',
    () => {
        document.getElementById('rechercheAlerte').value = '';
        document.getElementById('filtreType').value = 'tous';
        document.getElementById('filtrePriorite').value = 'toutes';
        document.getElementById('filtreStatut').value = 'tous';

        afficherAlertes();
    }
);

/* =========================================================
   19. ÉCOUTER LES FILTRES
========================================================= */

[
    'rechercheAlerte',
    'filtreType',
    'filtrePriorite',
    'filtreStatut'
].forEach(id => {
    document.getElementById(id).addEventListener(
        id === 'rechercheAlerte' ? 'input' : 'change',
        afficherAlertes
    );
});

/* =========================================================
   20. INITIALISATION
========================================================= */

chargerAlertes();
</script>

</body>
</html>
