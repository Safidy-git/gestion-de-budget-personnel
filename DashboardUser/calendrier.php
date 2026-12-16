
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
$pageActive = 'calendrier';
$prenom = $_SESSION['prenom'] ?? 'Utilisateur';

/* =========================================================
   2. PROTECTION CSRF
========================================================= */

if (empty($_SESSION['csrf_calendrier'])) {
    $_SESSION['csrf_calendrier'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_calendrier'];

/* =========================================================
   3. CRÉATION DE LA TABLE DES ÉVÉNEMENTS
========================================================= */

try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS calendar_events (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            title VARCHAR(100) NOT NULL,
            event_type ENUM(
                'revenu',
                'depense',
                'paiement',
                'rappel'
            ) NOT NULL DEFAULT 'rappel',
            event_date DATE NOT NULL,
            amount DECIMAL(15,2) NOT NULL DEFAULT 0,
            status ENUM(
                'prevu',
                'termine'
            ) NOT NULL DEFAULT 'prevu',
            note VARCHAR(500) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_calendar_user_date (user_id, event_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
          COLLATE=utf8mb4_unicode_ci
    ");
} catch (PDOException $e) {
    error_log('Calendrier BudgetApp : ' . $e->getMessage());

    http_response_code(500);
    exit('Impossible de préparer la table du calendrier.');
}

/* =========================================================
   4. FONCTIONS UTILITAIRES
========================================================= */

function calendrierJson($donnees, $code = 200)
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

function calendrierDateValide($date)
{
    if (!is_string($date)) {
        return false;
    }

    $objetDate = DateTime::createFromFormat('!Y-m-d', $date);

    return $objetDate
        && $objetDate->format('Y-m-d') === $date;
}

function calendrierLireEvenement($ligne)
{
    return [
        'id' => (int) $ligne['id'],
        'titre' => $ligne['title'],
        'type' => $ligne['event_type'],
        'date' => $ligne['event_date'],
        'montant' => (float) $ligne['amount'],
        'statut' => $ligne['status'],
        'note' => $ligne['note'] ?? ''
    ];
}

/* =========================================================
   5. API : LECTURE, AJOUT, MODIFICATION, SUPPRESSION
========================================================= */

/*
 * Le JavaScript communique avec cette même page.
 * Les requêtes sont séparées par le paramètre ?api=...
 */

if (isset($_GET['api'])) {

    try {

        /* -------------------------
           RÉCUPÉRER LES ÉVÉNEMENTS
        ------------------------- */

        if ($_GET['api'] === 'liste' && $_SERVER['REQUEST_METHOD'] === 'GET') {

            $stmt = $pdo->prepare("
                SELECT
                    id,
                    title,
                    event_type,
                    event_date,
                    amount,
                    status,
                    note
                FROM calendar_events
                WHERE user_id = :user_id
                ORDER BY event_date ASC, id DESC
            ");

            $stmt->execute([
                ':user_id' => $userId
            ]);

            $evenements = array_map(
                'calendrierLireEvenement',
                $stmt->fetchAll(PDO::FETCH_ASSOC)
            );

            calendrierJson([
                'success' => true,
                'evenements' => $evenements
            ]);
        }

        /* -------------------------
           VÉRIFIER LA MÉTHODE
        ------------------------- */

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            calendrierJson([
                'success' => false,
                'message' => 'Méthode non autorisée.'
            ], 405);
        }

        /* -------------------------
           VÉRIFIER LE TOKEN CSRF
        ------------------------- */

        $tokenRecu = $_POST['csrf_token'] ?? '';

        if (
            !is_string($tokenRecu)
            || !hash_equals($_SESSION['csrf_calendrier'], $tokenRecu)
        ) {
            calendrierJson([
                'success' => false,
                'message' => 'Session expirée. Recharge la page.'
            ], 403);
        }

        $action = $_POST['action'] ?? '';

        /* -------------------------
           AJOUTER OU MODIFIER
        ------------------------- */

        if ($action === 'enregistrer') {

            $id = filter_var(
                $_POST['id'] ?? '',
                FILTER_VALIDATE_INT
            );

            $titre = trim((string) ($_POST['titre'] ?? ''));
            $type = $_POST['type'] ?? '';
            $date = $_POST['date'] ?? '';
            $statut = $_POST['statut'] ?? '';
            $note = trim((string) ($_POST['note'] ?? ''));

            $montantSaisi = $_POST['montant'] ?? '';

            $typesAutorises = [
                'revenu',
                'depense',
                'paiement',
                'rappel'
            ];

            $statutsAutorises = [
                'prevu',
                'termine'
            ];

            if ($id === false || $id === null) {
                calendrierJson([
                    'success' => false,
                    'message' => 'Identifiant invalide.'
                ], 422);
            }

            if ($id < 0) {
                calendrierJson([
                    'success' => false,
                    'message' => 'Identifiant invalide.'
                ], 422);
            }

            if ($titre === '' || mb_strlen($titre) > 100) {
                calendrierJson([
                    'success' => false,
                    'message' => 'Le titre est obligatoire et limité à 100 caractères.'
                ], 422);
            }

            if (!in_array($type, $typesAutorises, true)) {
                calendrierJson([
                    'success' => false,
                    'message' => 'Type d’événement invalide.'
                ], 422);
            }

            if (!in_array($statut, $statutsAutorises, true)) {
                calendrierJson([
                    'success' => false,
                    'message' => 'Statut invalide.'
                ], 422);
            }

            if (!calendrierDateValide($date)) {
                calendrierJson([
                    'success' => false,
                    'message' => 'La date sélectionnée est invalide.'
                ], 422);
            }

            if (
                !is_string($montantSaisi)
                || $montantSaisi === ''
                || !is_numeric($montantSaisi)
            ) {
                $montantSaisi = '0';
            }

            $montant = (float) $montantSaisi;

            if (!is_finite($montant) || $montant < 0) {
                calendrierJson([
                    'success' => false,
                    'message' => 'Le montant doit être positif ou nul.'
                ], 422);
            }

            if ($montant > 9999999999999) {
                calendrierJson([
                    'success' => false,
                    'message' => 'Le montant est trop élevé.'
                ], 422);
            }

            if (mb_strlen($note) > 500) {
                calendrierJson([
                    'success' => false,
                    'message' => 'La note ne doit pas dépasser 500 caractères.'
                ], 422);
            }

            if ($type === 'rappel') {
                $montant = 0;
            }

            if ($id > 0) {

                /*
                 * La condition user_id empêche de modifier
                 * l'événement d'un autre utilisateur.
                 */

                $stmt = $pdo->prepare("
                    UPDATE calendar_events
                    SET
                        title = :title,
                        event_type = :event_type,
                        event_date = :event_date,
                        amount = :amount,
                        status = :status,
                        note = :note
                    WHERE id = :id
                      AND user_id = :user_id
                ");

                $stmt->execute([
                    ':title' => $titre,
                    ':event_type' => $type,
                    ':event_date' => $date,
                    ':amount' => $montant,
                    ':status' => $statut,
                    ':note' => $note !== '' ? $note : null,
                    ':id' => $id,
                    ':user_id' => $userId
                ]);

                if ($stmt->rowCount() === 0) {

                    $verification = $pdo->prepare("
                        SELECT id
                        FROM calendar_events
                        WHERE id = :id
                          AND user_id = :user_id
                    ");

                    $verification->execute([
                        ':id' => $id,
                        ':user_id' => $userId
                    ]);

                    if (!$verification->fetch()) {
                        calendrierJson([
                            'success' => false,
                            'message' => 'Événement introuvable.'
                        ], 404);
                    }
                }

                $message = 'Événement modifié avec succès.';

            } else {

                $stmt = $pdo->prepare("
                    INSERT INTO calendar_events (
                        user_id,
                        title,
                        event_type,
                        event_date,
                        amount,
                        status,
                        note
                    ) VALUES (
                        :user_id,
                        :title,
                        :event_type,
                        :event_date,
                        :amount,
                        :status,
                        :note
                    )
                ");

                $stmt->execute([
                    ':user_id' => $userId,
                    ':title' => $titre,
                    ':event_type' => $type,
                    ':event_date' => $date,
                    ':amount' => $montant,
                    ':status' => $statut,
                    ':note' => $note !== '' ? $note : null
                ]);

                $id = (int) $pdo->lastInsertId();

                $message = 'Événement ajouté avec succès.';
            }

            $stmt = $pdo->prepare("
                SELECT
                    id,
                    title,
                    event_type,
                    event_date,
                    amount,
                    status,
                    note
                FROM calendar_events
                WHERE id = :id
                  AND user_id = :user_id
            ");

            $stmt->execute([
                ':id' => $id,
                ':user_id' => $userId
            ]);

            $ligne = $stmt->fetch(PDO::FETCH_ASSOC);

            calendrierJson([
                'success' => true,
                'message' => $message,
                'evenement' => calendrierLireEvenement($ligne)
            ]);
        }

        /* -------------------------
           SUPPRIMER UN ÉVÉNEMENT
        ------------------------- */

        if ($action === 'supprimer') {

            $id = filter_var(
                $_POST['id'] ?? '',
                FILTER_VALIDATE_INT
            );

            if (!$id || $id < 1) {
                calendrierJson([
                    'success' => false,
                    'message' => 'Identifiant invalide.'
                ], 422);
            }

            $stmt = $pdo->prepare("
                DELETE FROM calendar_events
                WHERE id = :id
                  AND user_id = :user_id
            ");

            $stmt->execute([
                ':id' => $id,
                ':user_id' => $userId
            ]);

            if ($stmt->rowCount() === 0) {
                calendrierJson([
                    'success' => false,
                    'message' => 'Événement introuvable ou déjà supprimé.'
                ], 404);
            }

            calendrierJson([
                'success' => true,
                'message' => 'Événement supprimé avec succès.'
            ]);
        }

        calendrierJson([
            'success' => false,
            'message' => 'Action inconnue.'
        ], 400);

    } catch (PDOException $e) {

        error_log('API calendrier BudgetApp : ' . $e->getMessage());

        calendrierJson([
            'success' => false,
            'message' => 'Erreur de base de données. Vérifie la configuration.'
        ], 500);

    } catch (Throwable $e) {

        error_log('Erreur calendrier BudgetApp : ' . $e->getMessage());

        calendrierJson([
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

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Calendrier financier | BudgetApp</title>

    <link
        rel="stylesheet"
        href="../assets/bootstrap-5.0.2-dist/css/bootstrap.min.css"
    >

    <link
        rel="stylesheet"
        href="../assets/fontawesome/css/all.min.css"
    >

    <link
        rel="stylesheet"
        href="../assets/css/dashboarduser/calendrier.css"
    >
    <link rel="stylesheet" href="../assets/css/theme.css">

</head>

<body>

<?php require_once __DIR__ . '/../includes/Sidebar.php'; ?>

<main class="main-content">

    <header class="page-header">

        <div>
            <span class="page-eyebrow">ORGANISATION FINANCIÈRE</span>

            <h1>Calendrier financier</h1>

            <p>
                Planifie tes paiements, tes revenus et tes échéances.
            </p>
        </div>

        <button class="btn btn-add" id="ouvrirAjout" type="button">
            <i class="fas fa-plus me-2"></i>
            Ajouter un événement
        </button>

    </header>

    <!-- Message de retour -->
    <div
        id="messageCalendrier"
        class="alert d-none"
        role="status"
        aria-live="polite"
    ></div>

    <!-- Résumé -->
    <section class="summary-grid">

        <article class="summary-card">

            <div class="summary-icon icon-income">
                <i class="fas fa-arrow-down"></i>
            </div>

            <div>
                <p>Revenus attendus</p>
                <h2 id="totalRevenus">0 Ar</h2>
            </div>

        </article>

        <article class="summary-card">

            <div class="summary-icon icon-expense">
                <i class="fas fa-arrow-up"></i>
            </div>

            <div>
                <p>Dépenses prévues</p>
                <h2 id="totalDepenses">0 Ar</h2>
            </div>

        </article>

        <article class="summary-card">

            <div class="summary-icon icon-payment">
                <i class="fas fa-calendar-check"></i>
            </div>

            <div>
                <p>Échéances à venir</p>
                <h2 id="nombreEcheances">0</h2>
            </div>

        </article>

    </section>

    <section class="calendar-layout">

        <!-- Calendrier principal -->
        <div class="calendar-card">

            <div class="calendar-toolbar">

                <div>
                    <h2 id="titreMois">Calendrier</h2>

                    <p>
                        Sélectionne une date pour consulter les événements.
                    </p>
                </div>

                <div class="month-navigation">

                    <button
                        class="btn-nav"
                        id="moisPrecedent"
                        type="button"
                        aria-label="Mois précédent"
                    >
                        <i class="fas fa-chevron-left"></i>
                    </button>

                    <button
                        class="btn-today"
                        id="aujourdhui"
                        type="button"
                    >
                        Aujourd'hui
                    </button>

                    <button
                        class="btn-nav"
                        id="moisSuivant"
                        type="button"
                        aria-label="Mois suivant"
                    >
                        <i class="fas fa-chevron-right"></i>
                    </button>

                </div>

            </div>

            <div class="calendar-legend">
                <span>
                    <i class="legend-dot dot-income"></i>
                    Revenu
                </span>

                <span>
                    <i class="legend-dot dot-expense"></i>
                    Dépense
                </span>

                <span>
                    <i class="legend-dot dot-payment"></i>
                    Paiement
                </span>

                <span>
                    <i class="legend-dot dot-reminder"></i>
                    Rappel
                </span>
            </div>

            <div class="calendar-grid" id="calendrier">

                <div class="weekday">Lun</div>
                <div class="weekday">Mar</div>
                <div class="weekday">Mer</div>
                <div class="weekday">Jeu</div>
                <div class="weekday">Ven</div>
                <div class="weekday">Sam</div>
                <div class="weekday">Dim</div>

            </div>

        </div>

        <!-- Panneau latéral -->
        <aside class="calendar-side">

            <div class="side-card">

                <div class="side-card-header">

                    <div>
                        <h2>Événements du jour</h2>
                        <p id="dateSelectionnee">Sélectionne une date</p>
                    </div>

                    <i class="far fa-calendar-alt side-header-icon"></i>

                </div>

                <div id="evenementsJour" class="event-list">

                    <div class="empty-state">
                        <i class="far fa-calendar"></i>
                        <p>Chargement des événements...</p>
                    </div>

                </div>

                <button
                    class="btn-add-event"
                    id="ajouterDateSelectionnee"
                    type="button"
                >
                    <i class="fas fa-plus me-2"></i>
                    Ajouter à cette date
                </button>

            </div>

            <div class="side-card upcoming-card">

                <div class="side-card-header">

                    <div>
                        <h2>Prochaines échéances</h2>
                        <p>Les événements à venir</p>
                    </div>

                </div>

                <div id="listeEcheances" class="upcoming-list">

                    <div class="empty-state">
                        <p>Chargement...</p>
                    </div>

                </div>

            </div>

        </aside>

    </section>

</main>

<!-- Fenêtre d'ajout et de modification -->
<div
    class="modal fade"
    id="modalEvenement"
    tabindex="-1"
    aria-labelledby="titreModal"
    aria-hidden="true"
>
    <div class="modal-dialog modal-dialog-centered">

        <div class="modal-content event-modal">

            <div class="modal-header">

                <div>
                    <h2 class="modal-title" id="titreModal">
                        Nouvel événement
                    </h2>

                    <p>
                        Renseigne les informations de l'événement.
                    </p>
                </div>

                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="modal"
                    aria-label="Fermer"
                ></button>

            </div>

            <form id="formEvenement">

                <div class="modal-body">

                    <input type="hidden" id="eventId" value="">

                    <div class="mb-3">

                        <label for="eventTitre" class="form-label">
                            Titre de l'événement
                        </label>

                        <input
                            type="text"
                            class="form-control"
                            id="eventTitre"
                            placeholder="Ex. : Paiement du loyer"
                            maxlength="100"
                            required
                        >

                    </div>

                    <div class="row">

                        <div class="col-md-6 mb-3">

                            <label for="eventType" class="form-label">
                                Type
                            </label>

                            <select
                                id="eventType"
                                class="form-select"
                                required
                            >
                                <option value="revenu">Revenu</option>
                                <option value="depense">Dépense</option>
                                <option value="paiement">Paiement / dette</option>
                                <option value="rappel">Rappel</option>
                            </select>

                        </div>

                        <div class="col-md-6 mb-3">

                            <label for="eventStatut" class="form-label">
                                Statut
                            </label>

                            <select
                                id="eventStatut"
                                class="form-select"
                                required
                            >
                                <option value="prevu">Prévu</option>
                                <option value="termine">Terminé</option>
                            </select>

                        </div>

                    </div>

                    <div class="row">

                        <div class="col-md-6 mb-3">

                            <label for="eventDate" class="form-label">
                                Date
                            </label>

                            <input
                                type="date"
                                class="form-control"
                                id="eventDate"
                                required
                            >

                        </div>

                        <div class="col-md-6 mb-3">

                            <label for="eventMontant" class="form-label">
                                Montant (Ar)
                            </label>

                            <input
                                type="number"
                                class="form-control"
                                id="eventMontant"
                                min="0"
                                max="9999999999999"
                                step="1"
                                placeholder="Ex. : 50000"
                            >

                            <small class="text-muted">
                                Facultatif pour un rappel.
                            </small>

                        </div>

                    </div>

                    <div class="mb-2">

                        <label for="eventNote" class="form-label">
                            Note (facultatif)
                        </label>

                        <textarea
                            id="eventNote"
                            class="form-control"
                            rows="3"
                            maxlength="500"
                            placeholder="Ajouter un détail..."
                        ></textarea>

                    </div>

                    <p
                        class="form-error"
                        id="erreurFormulaire"
                        role="alert"
                    ></p>

                </div>

                <div class="modal-footer">

                    <button
                        type="button"
                        class="btn btn-light"
                        data-bs-dismiss="modal"
                    >
                        Annuler
                    </button>

                    <button
                        type="submit"
                        class="btn btn-save"
                        id="boutonEnregistrer"
                    >
                        Enregistrer
                    </button>

                </div>

            </form>

        </div>

    </div>
</div>

<!-- Fenêtre de confirmation de suppression -->
<div
    class="modal fade"
    id="modalSuppression"
    tabindex="-1"
    aria-hidden="true"
>
    <div class="modal-dialog modal-dialog-centered modal-sm">

        <div class="modal-content event-modal">

            <div class="modal-body p-4">

                <h2 class="h5 mb-3">
                    Supprimer cet événement ?
                </h2>

                <p class="text-muted small">
                    Cette action est définitive.
                </p>

                <div class="d-flex justify-content-end gap-2 mt-4">

                    <button
                        class="btn btn-light"
                        data-bs-dismiss="modal"
                        type="button"
                    >
                        Annuler
                    </button>

                    <button
                        class="btn btn-danger"
                        id="confirmerSuppression"
                        type="button"
                    >
                        Supprimer
                    </button>

                </div>

            </div>

        </div>

    </div>
</div>

<script src="../assets/bootstrap-5.0.2-dist/js/bootstrap.bundle.min.js"></script>

<script>
/* =========================================================
   6. CONFIGURATION JAVASCRIPT
========================================================= */
const URL_API = 'calendrier.php';
const TOKEN_CSRF = <?= json_encode($csrfToken) ?>;

const aujourdHui = new Date();
aujourdHui.setHours(0, 0, 0, 0);

const nomsMois = [
    'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin',
    'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'
];

const classesType = {
    revenu: 'event-income',
    depense: 'event-expense',
    paiement: 'event-payment',
    rappel: 'event-reminder'
};

const nomsType = {
    revenu: 'Revenu',
    depense: 'Dépense',
    paiement: 'Paiement',
    rappel: 'Rappel'
};

const iconesType = {
    revenu: 'fa-arrow-down',
    depense: 'fa-arrow-up',
    paiement: 'fa-calendar-check',
    rappel: 'fa-bell'
};

let evenements = [];

let moisAffiche = new Date(
    aujourdHui.getFullYear(),
    aujourdHui.getMonth(),
    1
);

let dateSelectionnee = dateLocale(aujourdHui);
let idASupprimer = null;
let requeteEnCours = false;

const modalEvenement = new bootstrap.Modal(
    document.getElementById('modalEvenement')
);

const modalSuppression = new bootstrap.Modal(
    document.getElementById('modalSuppression')
);

/* =========================================================
   7. FONCTIONS GÉNÉRALES
========================================================= */

function dateLocale(date) {
    const annee = date.getFullYear();
    const mois = String(date.getMonth() + 1).padStart(2, '0');
    const jour = String(date.getDate()).padStart(2, '0');

    return `${annee}-${mois}-${jour}`;
}

function formaterMontant(montant) {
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
    const element = document.getElementById('messageCalendrier');

    element.className = `alert alert-${type}`;
    element.textContent = message;

    element.classList.remove('d-none');

    window.setTimeout(() => {
        element.classList.add('d-none');
    }, 4500);
}

async function envoyerRequete(action, donnees = {}) {
    const formulaire = new FormData();

    formulaire.append('csrf_token', TOKEN_CSRF);
    formulaire.append('action', action);

    Object.entries(donnees).forEach(([cle, valeur]) => {
        formulaire.append(cle, valeur ?? '');
    });

    const reponse = await fetch(`${URL_API}?api=action`, {
        method: 'POST',
        body: formulaire,
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        },
        credentials: 'same-origin'
    });

    const resultat = await reponse.json();

    if (!reponse.ok || !resultat.success) {
        throw new Error(
            resultat.message || 'Une erreur est survenue.'
        );
    }

    return resultat;
}

/* =========================================================
   8. CHARGER LES ÉVÉNEMENTS DEPUIS MYSQL
========================================================= */

async function chargerEvenements() {
    try {
        const reponse = await fetch(`${URL_API}?api=liste`, {
            method: 'GET',
            headers: {
                'Accept': 'application/json'
            },
            credentials: 'same-origin',
            cache: 'no-store'
        });

        const resultat = await reponse.json();

        if (!reponse.ok || !resultat.success) {
            throw new Error(
                resultat.message || 'Impossible de charger les événements.'
            );
        }

        evenements = resultat.evenements || [];

        actualiserAffichage();

    } catch (erreur) {
        console.error(erreur);

        document.getElementById('evenementsJour').innerHTML = `
            <div class="empty-state">
                <i class="fas fa-exclamation-circle"></i>
                <p>Impossible de charger les événements.</p>
            </div>
        `;

        afficherMessage(erreur.message, 'danger');
    }
}

/* =========================================================
   9. CALCUL DU RÉSUMÉ
========================================================= */

function actualiserResume() {
    const anneeAffichee = moisAffiche.getFullYear();
    const numeroMoisAffiche = moisAffiche.getMonth() + 1;

    const evenementsMois = evenements.filter(e => {
        const [annee, mois] = e.date.split('-').map(Number);

        return annee === anneeAffichee
            && mois === numeroMoisAffiche;
    });

    const revenus = evenementsMois
        .filter(e => e.type === 'revenu' && e.statut === 'prevu')
        .reduce((total, e) => total + Number(e.montant || 0), 0);

    const depenses = evenementsMois
        .filter(e =>
            ['depense', 'paiement'].includes(e.type)
            && e.statut === 'prevu'
        )
        .reduce((total, e) => total + Number(e.montant || 0), 0);

    const aujourdHuiTexte = dateLocale(aujourdHui);

    const echeances = evenements.filter(e =>
        e.date >= aujourdHuiTexte
        && e.statut === 'prevu'
        && ['depense', 'paiement'].includes(e.type)
    ).length;

    document.getElementById('totalRevenus').textContent =
        formaterMontant(revenus);

    document.getElementById('totalDepenses').textContent =
        formaterMontant(depenses);

    document.getElementById('nombreEcheances').textContent =
        echeances;
}

/* =========================================================
   10. AFFICHER LE CALENDRIER
========================================================= */

function afficherCalendrier() {
    const conteneur = document.getElementById('calendrier');

    conteneur.innerHTML = `
        <div class="weekday">Lun</div>
        <div class="weekday">Mar</div>
        <div class="weekday">Mer</div>
        <div class="weekday">Jeu</div>
        <div class="weekday">Ven</div>
        <div class="weekday">Sam</div>
        <div class="weekday">Dim</div>
    `;

    document.getElementById('titreMois').textContent =
        `${nomsMois[moisAffiche.getMonth()]} ${moisAffiche.getFullYear()}`;

    const premierJour = new Date(
        moisAffiche.getFullYear(),
        moisAffiche.getMonth(),
        1
    );

    const decalage = (premierJour.getDay() + 6) % 7;

    const nombreJours = new Date(
        moisAffiche.getFullYear(),
        moisAffiche.getMonth() + 1,
        0
    ).getDate();

    const joursPrecedents = new Date(
        moisAffiche.getFullYear(),
        moisAffiche.getMonth(),
        0
    ).getDate();

    for (let i = 0; i < 42; i++) {
        let jour;
        let date;
        let horsMois = false;

        if (i < decalage) {
            jour = joursPrecedents - decalage + i + 1;

            date = new Date(
                moisAffiche.getFullYear(),
                moisAffiche.getMonth() - 1,
                jour
            );

            horsMois = true;

        } else if (i >= decalage + nombreJours) {
            jour = i - decalage - nombreJours + 1;

            date = new Date(
                moisAffiche.getFullYear(),
                moisAffiche.getMonth() + 1,
                jour
            );

            horsMois = true;

        } else {
            jour = i - decalage + 1;

            date = new Date(
                moisAffiche.getFullYear(),
                moisAffiche.getMonth(),
                jour
            );
        }

        const dateTexte = dateLocale(date);

        const evenementsDate = evenements.filter(
            e => e.date === dateTexte
        );

        const caseJour = document.createElement('button');

        caseJour.type = 'button';
        caseJour.className = 'calendar-day';

        if (horsMois) {
            caseJour.classList.add('outside-month');
        }

        if (dateTexte === dateLocale(aujourdHui)) {
            caseJour.classList.add('is-today');
        }

        if (dateTexte === dateSelectionnee) {
            caseJour.classList.add('is-selected');
        }

        const apercus = evenementsDate.slice(0, 2).map(e => `
            <span
                class="day-event ${classesType[e.type]}"
                title="${echapperHTML(e.titre)}"
            >
                ${echapperHTML(e.titre)}
            </span>
        `).join('');

        const surplus = evenementsDate.length > 2
            ? `<span class="more-events">+${evenementsDate.length - 2} autres</span>`
            : '';

        caseJour.innerHTML = `
            <span class="day-number">${jour}</span>
            <div class="day-events">${apercus}${surplus}</div>
        `;

        caseJour.addEventListener('click', () => {
            dateSelectionnee = dateTexte;

            afficherCalendrier();
            afficherEvenementsJour();
        });

        conteneur.appendChild(caseJour);
    }

    actualiserResume();
}

/* =========================================================
   11. CRÉER UNE CARTE D'ÉVÉNEMENT
========================================================= */

function boutonActions(evenement) {
    return `
        <div class="event-actions">

            <button
                type="button"
                class="icon-action"
                title="Modifier"
                aria-label="Modifier"
                data-action="modifier"
                data-id="${evenement.id}"
            >
                <i class="fas fa-pen"></i>
            </button>

            <button
                type="button"
                class="icon-action delete-action"
                title="Supprimer"
                aria-label="Supprimer"
                data-action="supprimer"
                data-id="${evenement.id}"
            >
                <i class="fas fa-trash"></i>
            </button>

        </div>
    `;
}

function creerCarteEvenement(evenement, afficherDate = false) {
    const carte = document.createElement('article');

    carte.className = 'event-item';

    const montantHTML = Number(evenement.montant) > 0
        ? `<strong>${formaterMontant(evenement.montant)}</strong>`
        : '';

    const dateOuType = afficherDate
        ? formaterDate(evenement.date)
        : nomsType[evenement.type];

    const statutHTML = `
        <span class="status-badge ${
            evenement.statut === 'termine'
                ? 'status-done'
                : 'status-planned'
        }">
            ${evenement.statut === 'termine' ? 'Terminé' : 'Prévu'}
        </span>
    `;

    carte.innerHTML = `
        <div class="event-type-icon ${classesType[evenement.type]}">
            <i class="fas ${iconesType[evenement.type]}"></i>
        </div>

        <div class="event-info">

            <h3>${echapperHTML(evenement.titre)}</h3>

            <p>${echapperHTML(dateOuType)}</p>

            ${montantHTML}

            ${statutHTML}

        </div>

        ${boutonActions(evenement)}
    `;

    if (evenement.note) {
        carte.title = evenement.note;
    }

    return carte;
}

/* =========================================================
   12. ÉVÉNEMENTS DU JOUR
========================================================= */

function afficherEvenementsJour() {
    const conteneur = document.getElementById('evenementsJour');

    document.getElementById('dateSelectionnee').textContent =
        formaterDate(dateSelectionnee);

    conteneur.innerHTML = '';

    const liste = evenements
        .filter(e => e.date === dateSelectionnee)
        .sort((a, b) => a.titre.localeCompare(b.titre, 'fr'));

    if (liste.length === 0) {
        conteneur.innerHTML = `
            <div class="empty-state">
                <i class="far fa-calendar"></i>
                <p>Aucun événement à cette date.</p>
            </div>
        `;

        return;
    }

    liste.forEach(evenement => {
        conteneur.appendChild(creerCarteEvenement(evenement));
    });
}

/* =========================================================
   13. PROCHAINES ÉCHÉANCES
========================================================= */

function afficherProchainesEcheances() {
    const conteneur = document.getElementById('listeEcheances');

    conteneur.innerHTML = '';

    const aujourdHuiTexte = dateLocale(aujourdHui);

    const prochaines = evenements
        .filter(e =>
            e.date >= aujourdHuiTexte
            && e.statut === 'prevu'
        )
        .sort((a, b) =>
            a.date.localeCompare(b.date)
            || a.titre.localeCompare(b.titre, 'fr')
        )
        .slice(0, 5);

    if (prochaines.length === 0) {
        conteneur.innerHTML = `
            <div class="empty-state">
                <i class="fas fa-check-circle"></i>
                <p>Aucune échéance à venir.</p>
            </div>
        `;

        return;
    }

    prochaines.forEach(evenement => {
        conteneur.appendChild(
            creerCarteEvenement(evenement, true)
        );
    });
}

/* =========================================================
   14. RAFRAÎCHIR L'INTERFACE
========================================================= */

function actualiserAffichage() {
    afficherCalendrier();
    afficherEvenementsJour();
    afficherProchainesEcheances();
}

/* =========================================================
   15. OUVRIR LE FORMULAIRE
========================================================= */

function ouvrirFormulaire(evenement = null, date = dateSelectionnee) {
    document.getElementById('formEvenement').reset();

    document.getElementById('erreurFormulaire').textContent = '';

    document.getElementById('titreModal').textContent =
        evenement ? 'Modifier l’événement' : 'Nouvel événement';

    document.getElementById('eventId').value =
        evenement ? evenement.id : '';

    document.getElementById('eventTitre').value =
        evenement ? evenement.titre : '';

    document.getElementById('eventType').value =
        evenement ? evenement.type : 'depense';

    document.getElementById('eventStatut').value =
        evenement ? evenement.statut : 'prevu';

    document.getElementById('eventDate').value =
        evenement ? evenement.date : date;

    document.getElementById('eventMontant').value =
        evenement ? evenement.montant : '';

    document.getElementById('eventNote').value =
        evenement ? evenement.note : '';

    modalEvenement.show();
}

/* =========================================================
   16. BOUTONS D'AJOUT ET NAVIGATION
========================================================= */

document.getElementById('ouvrirAjout').addEventListener('click', () => {
    ouvrirFormulaire();
});

document.getElementById('ajouterDateSelectionnee')
    .addEventListener('click', () => {
        ouvrirFormulaire(null, dateSelectionnee);
    });

document.getElementById('moisPrecedent').addEventListener('click', () => {
    moisAffiche = new Date(
        moisAffiche.getFullYear(),
        moisAffiche.getMonth() - 1,
        1
    );

    actualiserAffichage();
});

document.getElementById('moisSuivant').addEventListener('click', () => {
    moisAffiche = new Date(
        moisAffiche.getFullYear(),
        moisAffiche.getMonth() + 1,
        1
    );

    actualiserAffichage();
});

document.getElementById('aujourdhui').addEventListener('click', () => {
    moisAffiche = new Date(
        aujourdHui.getFullYear(),
        aujourdHui.getMonth(),
        1
    );

    dateSelectionnee = dateLocale(aujourdHui);

    actualiserAffichage();
});

/* =========================================================
   17. ENREGISTRER OU MODIFIER UN ÉVÉNEMENT
========================================================= */

document.getElementById('formEvenement')
    .addEventListener('submit', async event => {

        event.preventDefault();

        if (requeteEnCours) {
            return;
        }

        const bouton = document.getElementById('boutonEnregistrer');
        const erreur = document.getElementById('erreurFormulaire');

        const titre = document.getElementById('eventTitre').value.trim();
        const type = document.getElementById('eventType').value;
        const statut = document.getElementById('eventStatut').value;
        const date = document.getElementById('eventDate').value;
        const montantSaisi = document.getElementById('eventMontant').value;
        const note = document.getElementById('eventNote').value.trim();

        const montant = montantSaisi === ''
            ? 0
            : Number(montantSaisi);

        const id = document.getElementById('eventId').value;

        erreur.textContent = '';

        if (!titre || !date) {
            erreur.textContent = 'Le titre et la date sont obligatoires.';
            return;
        }

        if (!Number.isFinite(montant) || montant < 0) {
            erreur.textContent = 'Le montant doit être positif ou nul.';
            return;
        }

        requeteEnCours = true;
        bouton.disabled = true;
        bouton.textContent = 'Enregistrement...';

        try {
            const resultat = await envoyerRequete('enregistrer', {
                id: id || '0',
                titre,
                type,
                statut,
                date,
                montant: type === 'rappel' ? 0 : montant,
                note
            });

            const evenement = resultat.evenement;

            const index = evenements.findIndex(
                e => e.id === evenement.id
            );

            if (index >= 0) {
                evenements[index] = evenement;
            } else {
                evenements.push(evenement);
            }

            dateSelectionnee = evenement.date;

            const [annee, mois] = evenement.date.split('-').map(Number);

            moisAffiche = new Date(annee, mois - 1, 1);

            modalEvenement.hide();

            actualiserAffichage();

            afficherMessage(resultat.message);

        } catch (erreurRequete) {
            erreur.textContent = erreurRequete.message;

        } finally {
            requeteEnCours = false;
            bouton.disabled = false;
            bouton.textContent = 'Enregistrer';
        }
    });

/* =========================================================
   18. MODIFIER OU DEMANDER LA SUPPRESSION
========================================================= */

document.addEventListener('click', event => {
    const bouton = event.target.closest('[data-action]');

    if (!bouton) {
        return;
    }

    const id = Number(bouton.dataset.id);
    const action = bouton.dataset.action;

    const evenement = evenements.find(e => e.id === id);

    if (!evenement) {
        return;
    }

    if (action === 'modifier') {
        ouvrirFormulaire(evenement);
    }

    if (action === 'supprimer') {
        idASupprimer = id;
        modalSuppression.show();
    }
});

/* =========================================================
   19. SUPPRIMER DÉFINITIVEMENT UN ÉVÉNEMENT
========================================================= */

document.getElementById('confirmerSuppression')
    .addEventListener('click', async () => {

        if (idASupprimer === null || requeteEnCours) {
            return;
        }

        const bouton = document.getElementById('confirmerSuppression');
        const id = idASupprimer;

        requeteEnCours = true;
        bouton.disabled = true;
        bouton.textContent = 'Suppression...';

        try {
            const resultat = await envoyerRequete('supprimer', {
                id
            });

            evenements = evenements.filter(e => e.id !== id);

            idASupprimer = null;

            modalSuppression.hide();

            actualiserAffichage();

            afficherMessage(resultat.message);

        } catch (erreur) {
            afficherMessage(erreur.message, 'danger');

        } finally {
            requeteEnCours = false;
            bouton.disabled = false;
            bouton.textContent = 'Supprimer';
        }
    });

/* =========================================================
   20. INITIALISATION
========================================================= */

chargerEvenements();
</script>

</body>
</html>
