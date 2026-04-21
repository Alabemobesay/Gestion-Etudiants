<?php
// absences.php — CRUD + recherche + filtres + détails + export + pagination
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once "db.php";

// ------------------------------
// Helpers
// ------------------------------
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function redirect($url = "absences.php") {
    header("Location: $url");
    exit;
}

$msg = "";
$err = "";

// ------------------------------
// Params
// ------------------------------
$action = $_GET['action'] ?? 'list';
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Recherche / filtres
$q = trim($_GET['q'] ?? "");
$id_filiere = isset($_GET['id_filiere']) && $_GET['id_filiere'] !== "" ? (int)$_GET['id_filiere'] : null;
$id_annee   = isset($_GET['id_annee']) && $_GET['id_annee'] !== "" ? (int)$_GET['id_annee'] : null;
$id_module  = isset($_GET['id_module']) && $_GET['id_module'] !== "" ? (int)$_GET['id_module'] : null;

// justifiee: "" (tous), "1" (oui), "0" (non)
$justifiee = (isset($_GET['justifiee']) ? trim($_GET['justifiee']) : "");

// filtre date
$date_from = trim($_GET['date_from'] ?? "");
$date_to   = trim($_GET['date_to'] ?? "");

// Pagination
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

// ------------------------------
// Helper conserver filtres dans liens
// ------------------------------
function buildQuery($overrides = []) {
    $base = $_GET;
    foreach ($overrides as $k => $v) {
        if ($v === null) unset($base[$k]);
        else $base[$k] = $v;
    }
    return http_build_query($base);
}

// ------------------------------
// EXPORT CSV (avec mêmes filtres que list)
// ------------------------------
if ($action === 'export') {
    $where = [];
    $params = [];
    $types = "";

    if ($q !== "") {
        $where[] = "(
            e.matricule LIKE CONCAT('%', ?, '%')
            OR e.cne LIKE CONCAT('%', ?, '%')
            OR e.cni LIKE CONCAT('%', ?, '%')
            OR e.nom LIKE CONCAT('%', ?, '%')
            OR e.prenom LIKE CONCAT('%', ?, '%')
            OR m.code LIKE CONCAT('%', ?, '%')
            OR m.intitule LIKE CONCAT('%', ?, '%')
            OR a.motif LIKE CONCAT('%', ?, '%')
        )";
        $params = array_merge($params, [$q,$q,$q,$q,$q,$q,$q,$q]);
        $types .= "ssssssss";
    }

    if ($id_filiere !== null) { $where[] = "i.id_filiere = ?"; $params[] = $id_filiere; $types .= "i"; }
    if ($id_annee   !== null) { $where[] = "i.id_annee = ?";   $params[] = $id_annee;   $types .= "i"; }
    if ($id_module  !== null) { $where[] = "a.id_module = ?";  $params[] = $id_module;  $types .= "i"; }

    if ($justifiee !== "" && ($justifiee === "1" || $justifiee === "0")) {
        $where[] = "a.justifiee = ?";
        $params[] = (int)$justifiee;
        $types .= "i";
    }

    if ($date_from !== "") { $where[] = "a.date_absence >= ?"; $params[] = $date_from; $types .= "s"; }
    if ($date_to   !== "") { $where[] = "a.date_absence <= ?"; $params[] = $date_to;   $types .= "s"; }

    $whereSql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

    $sql = "
        SELECT
            a.id_absence,
            a.date_absence,
            a.justifiee,
            a.motif,
            a.id_inscription,
            a.id_module,
            e.matricule,
            e.nom,
            e.prenom,
            f.intitule AS filiere,
            aa.libelle AS annee,
            m.code AS module_code,
            m.intitule AS module_intitule
        FROM absence a
        JOIN inscription i ON i.id_inscription = a.id_inscription
        JOIN etudiant e ON e.id_etudiant = i.id_etudiant
        JOIN filiere f ON f.id_filiere = i.id_filiere
        JOIN annee_academique aa ON aa.id_annee = i.id_annee
        JOIN module m ON m.id_module = a.id_module
        $whereSql
        ORDER BY a.id_absence DESC
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) { http_response_code(500); exit("Erreur SQL"); }
    if ($types !== "") $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="absences.csv"');

    $out = fopen('php://output', 'w');
    fputcsv($out, [
        "id_absence","date_absence","justifiee","motif",
        "id_inscription","id_module",
        "matricule","nom","prenom","filiere","annee",
        "module_code","module_intitule"
    ]);

    while ($row = $res->fetch_assoc()) {
        // rendre justifiee plus lisible
        $row['justifiee'] = ((int)$row['justifiee'] === 1) ? "Oui" : "Non";
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

// ------------------------------
// Données pour filtres (filière / année / module / inscriptions)
// ------------------------------
$filieres = $conn->query("SELECT id_filiere, code, intitule FROM filiere ORDER BY intitule");
$annees = $conn->query("SELECT id_annee, libelle FROM annee_academique ORDER BY date_debut DESC");
$modules = $conn->query("
    SELECT m.id_module, m.code, m.intitule, f.intitule AS filiere
    FROM module m
    JOIN filiere f ON f.id_filiere = m.id_filiere
    ORDER BY f.intitule, m.intitule
");

// Inscriptions (pour l'ajout / edit)
$inscriptionsList = $conn->query("
    SELECT i.id_inscription,
           e.matricule, e.nom, e.prenom,
           f.intitule AS filiere,
           aa.libelle AS annee,
           i.statut_inscription,
           i.id_filiere
    FROM inscription i
    JOIN etudiant e ON e.id_etudiant = i.id_etudiant
    JOIN filiere f ON f.id_filiere = i.id_filiere
    JOIN annee_academique aa ON aa.id_annee = i.id_annee
    ORDER BY aa.date_debut DESC, f.intitule, e.nom, e.prenom
");

// ------------------------------
// AJOUT absence (POST)
// ------------------------------
if ($action === 'add' && isset($_POST['submit_add'])) {
    $date_absence = trim($_POST['date_absence'] ?? "");
    $just = isset($_POST['justifiee']) ? (int)$_POST['justifiee'] : 0;
    $motif = trim($_POST['motif'] ?? "");
    $id_inscription = (int)($_POST['id_inscription'] ?? 0);
    $id_module_post = (int)($_POST['id_module'] ?? 0);

    if ($date_absence === "" || $id_inscription <= 0 || $id_module_post <= 0) {
        $err = "❌ Champs obligatoires manquants (date, inscription, module).";
    } elseif (!in_array($just, [0,1], true)) {
        $err = "❌ Valeur 'justifiée' invalide.";
    } else {
        // Cohérence: module doit correspondre à la filière de l'inscription
        $chk = $conn->prepare("
            SELECT i.id_filiere AS fil_insc, m.id_filiere AS fil_mod
            FROM inscription i
            JOIN module m ON m.id_module = ?
            WHERE i.id_inscription = ?
        ");
        $chk->bind_param("ii", $id_module_post, $id_inscription);
        $chk->execute();
        $row = $chk->get_result()->fetch_assoc();

        if (!$row) {
            $err = "❌ Inscription ou module introuvable.";
        } elseif ((int)$row['fil_insc'] !== (int)$row['fil_mod']) {
            $err = "❌ Incohérence : le module ne correspond pas à la filière de l’inscription.";
        } else {
            $stmt = $conn->prepare("
                INSERT INTO absence (date_absence, justifiee, motif, id_inscription, id_module)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("sisii", $date_absence, $just, $motif, $id_inscription, $id_module_post);
            if ($stmt->execute()) {
                redirect("absences.php?msg=add_ok");
            } else {
                $err = "❌ Erreur d'ajout : " . h($conn->error);
            }
        }
    }
}

// ------------------------------
// MODIFIER absence (POST)
// Autorisé: date_absence / justifiee / motif / id_inscription / id_module
// (avec cohérence module <-> filière inscription)
// ------------------------------
if ($action === 'edit' && isset($_POST['submit_edit'])) {
    $id_abs = (int)($_POST['id'] ?? 0);
    $date_absence = trim($_POST['date_absence'] ?? "");
    $just = isset($_POST['justifiee']) ? (int)$_POST['justifiee'] : 0;
    $motif = trim($_POST['motif'] ?? "");
    $id_inscription = (int)($_POST['id_inscription'] ?? 0);
    $id_module_post = (int)($_POST['id_module'] ?? 0);

    if ($id_abs <= 0 || $date_absence === "" || $id_inscription <= 0 || $id_module_post <= 0) {
        $err = "❌ Champs obligatoires manquants.";
    } elseif (!in_array($just, [0,1], true)) {
        $err = "❌ Valeur 'justifiée' invalide.";
    } else {
        // Cohérence filière
        $chk = $conn->prepare("
            SELECT i.id_filiere AS fil_insc, m.id_filiere AS fil_mod
            FROM inscription i
            JOIN module m ON m.id_module = ?
            WHERE i.id_inscription = ?
        ");
        $chk->bind_param("ii", $id_module_post, $id_inscription);
        $chk->execute();
        $row = $chk->get_result()->fetch_assoc();

        if (!$row) {
            $err = "❌ Inscription ou module introuvable.";
        } elseif ((int)$row['fil_insc'] !== (int)$row['fil_mod']) {
            $err = "❌ Incohérence : le module ne correspond pas à la filière de l’inscription.";
        } else {
            $stmt = $conn->prepare("
                UPDATE absence
                SET date_absence=?, justifiee=?, motif=?, id_inscription=?, id_module=?
                WHERE id_absence=?
            ");
            $stmt->bind_param("sisiii", $date_absence, $just, $motif, $id_inscription, $id_module_post, $id_abs);

            if ($stmt->execute()) {
                redirect("absences.php?msg=edit_ok");
            } else {
                $err = "❌ Erreur de modification : " . h($conn->error);
            }
        }
    }
}

// ------------------------------
// SUPPRIMER absence (GET)
// ------------------------------
if ($action === 'delete' && $id > 0) {
    $stmt = $conn->prepare("DELETE FROM absence WHERE id_absence=?");
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) {
        redirect("absences.php?msg=del_ok");
    } else {
        $err = "❌ Erreur de suppression : " . h($conn->error);
    }
}

// ------------------------------
// Messages rapides
// ------------------------------
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'add_ok')  $msg = "✅ Absence ajoutée avec succès.";
    if ($_GET['msg'] === 'edit_ok') $msg = "✅ Absence modifiée avec succès.";
    if ($_GET['msg'] === 'del_ok')  $msg = "✅ Absence supprimée.";
}

// ------------------------------
// VIEW: Détails absence
// ------------------------------
$absence = null;
if ($action === 'view' && $id > 0) {
    $stmt = $conn->prepare("
        SELECT
            a.*,
            e.matricule, e.nom, e.prenom,
            f.intitule AS filiere,
            aa.libelle AS annee,
            m.code AS module_code, m.intitule AS module_intitule
        FROM absence a
        JOIN inscription i ON i.id_inscription = a.id_inscription
        JOIN etudiant e ON e.id_etudiant = i.id_etudiant
        JOIN filiere f ON f.id_filiere = i.id_filiere
        JOIN annee_academique aa ON aa.id_annee = i.id_annee
        JOIN module m ON m.id_module = a.id_module
        WHERE a.id_absence=?
    ");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $absence = $stmt->get_result()->fetch_assoc();
}

// ------------------------------
// VIEW: Edit load absence
// ------------------------------
$editAbs = null;
if ($action === 'edit' && $id > 0 && !isset($_POST['submit_edit'])) {
    $stmt = $conn->prepare("SELECT * FROM absence WHERE id_absence=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $editAbs = $stmt->get_result()->fetch_assoc();
}

// ------------------------------
// LIST: récupérer liste + total (avec filtres)
// ------------------------------
$where = [];
$params = [];
$types = "";

if ($q !== "") {
    $where[] = "(
        e.matricule LIKE CONCAT('%', ?, '%')
        OR e.cne LIKE CONCAT('%', ?, '%')
        OR e.cni LIKE CONCAT('%', ?, '%')
        OR e.nom LIKE CONCAT('%', ?, '%')
        OR e.prenom LIKE CONCAT('%', ?, '%')
        OR m.code LIKE CONCAT('%', ?, '%')
        OR m.intitule LIKE CONCAT('%', ?, '%')
        OR a.motif LIKE CONCAT('%', ?, '%')
    )";
    $params = array_merge($params, [$q,$q,$q,$q,$q,$q,$q,$q]);
    $types .= "ssssssss";
}

if ($id_filiere !== null) { $where[] = "i.id_filiere = ?"; $params[] = $id_filiere; $types .= "i"; }
if ($id_annee   !== null) { $where[] = "i.id_annee = ?";   $params[] = $id_annee;   $types .= "i"; }
if ($id_module  !== null) { $where[] = "a.id_module = ?";  $params[] = $id_module;  $types .= "i"; }

if ($justifiee !== "" && ($justifiee === "1" || $justifiee === "0")) {
    $where[] = "a.justifiee = ?";
    $params[] = (int)$justifiee;
    $types .= "i";
}

if ($date_from !== "") { $where[] = "a.date_absence >= ?"; $params[] = $date_from; $types .= "s"; }
if ($date_to   !== "") { $where[] = "a.date_absence <= ?"; $params[] = $date_to;   $types .= "s"; }

$whereSql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

// Total
$sqlCount = "
    SELECT COUNT(*) AS total
    FROM absence a
    JOIN inscription i ON i.id_inscription = a.id_inscription
    JOIN etudiant e ON e.id_etudiant = i.id_etudiant
    JOIN module m ON m.id_module = a.id_module
    $whereSql
";
$stmtC = $conn->prepare($sqlCount);
if ($types !== "") $stmtC->bind_param($types, ...$params);
$stmtC->execute();
$total = (int)($stmtC->get_result()->fetch_assoc()['total'] ?? 0);
$totalPages = max(1, (int)ceil($total / $perPage));

// Liste
$sqlList = "
    SELECT
        a.id_absence, a.date_absence, a.justifiee, a.motif,
        e.matricule, e.nom, e.prenom,
        f.intitule AS filiere,
        aa.libelle AS annee,
        m.code AS module_code, m.intitule AS module_intitule
    FROM absence a
    JOIN inscription i ON i.id_inscription = a.id_inscription
    JOIN etudiant e ON e.id_etudiant = i.id_etudiant
    JOIN filiere f ON f.id_filiere = i.id_filiere
    JOIN annee_academique aa ON aa.id_annee = i.id_annee
    JOIN module m ON m.id_module = a.id_module
    $whereSql
    ORDER BY a.id_absence DESC
    LIMIT ? OFFSET ?
";
$stmtL = $conn->prepare($sqlList);
if (!$stmtL) { $err = "❌ Erreur SQL : " . h($conn->error); }

$typesList = $types . "ii";
$paramsList = array_merge($params, [$perPage, $offset]);
$stmtL->bind_param($typesList, ...$paramsList);
$stmtL->execute();
$list = $stmtL->get_result();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>Gestion des absences</title>
<style>
    body{margin:0;font-family:Arial;background:#f4f6f9;color:#111}
    .nav{background:#1e293b;padding:14px 24px;display:flex;gap:14px;align-items:center}
    .nav a{color:#fff;text-decoration:none;font-weight:600}
    .wrap{max-width:1200px;margin:0 auto;padding:24px}
    .grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}
    .card{background:#fff;border-radius:10px;box-shadow:0 10px 24px rgba(0,0,0,.06);padding:16px}
    h1{margin:0 0 14px}
    h2{margin:0 0 10px;font-size:18px;color:#1e293b}
    .msg{padding:10px 12px;border-radius:8px;margin:10px 0}
    .ok{background:#e8fff2;border:1px solid #baf2d0}
    .bad{background:#ffecec;border:1px solid #ffb7b7}
    label{font-size:13px;color:#333}
    input,select,textarea{width:100%;padding:9px;border:1px solid #ddd;border-radius:8px;margin-top:6px;margin-bottom:10px}
    textarea{min-height:70px;resize:vertical}
    .row{display:grid;grid-template-columns:1fr 1fr;gap:10px}
    button{background:#2563eb;color:#fff;border:none;padding:10px 12px;border-radius:8px;cursor:pointer;font-weight:700}
    button:hover{background:#1e40af}
    .btn{display:inline-block;padding:7px 10px;border-radius:8px;text-decoration:none;font-weight:700}
    .btn-dark{background:#111827;color:#fff}
    .btn-red{background:#dc2626;color:#fff}
    .btn-gray{background:#6b7280;color:#fff}
    table{width:100%;border-collapse:collapse;background:#fff;border-radius:10px;overflow:hidden}
    th,td{padding:10px;border-bottom:1px solid #eee;text-align:center}
    th{background:#2563eb;color:#fff}
    .topbar{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap}
    .pagination{display:flex;gap:8px;align-items:center;justify-content:flex-end;margin-top:12px}
    .badge{display:inline-block;padding:3px 8px;border-radius:999px;font-size:12px;font-weight:700}
    .b-oui{background:#e8fff2;color:#0f7a3a}
    .b-non{background:#fff3e6;color:#9a4d00}
    .muted{color:#6b7280;font-size:13px}
</style>
</head>
<body>

<div class="nav">
    <a href="index.php">🏠 Accueil</a>
    <a href="etudiants.php">🎓 Étudiants</a>
    <a href="absences.php">🚫 Absences</a>
    <a class="btn btn-gray" href="absences.php?<?= h(buildQuery(['action'=>'export'])) ?>">⬇ Export CSV</a>
</div>

<div class="wrap">
    <h1>Gestion des absences</h1>

    <?php if ($msg): ?><div class="msg ok"><?= h($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="msg bad"><?= h($err) ?></div><?php endif; ?>

    <?php if ($action === 'view' && $absence): ?>
        <div class="card">
            <div class="topbar">
                <h2>📌 Détails absence</h2>
                <div>
                    <a class="btn btn-dark" href="absences.php?<?= h(buildQuery(['action'=>'edit','id'=>$absence['id_absence']])) ?>">✏ Modifier</a>
                    <a class="btn btn-gray" href="absences.php">⬅ Retour</a>
                </div>
            </div>

            <p><b>ID:</b> <?= (int)$absence['id_absence'] ?> | <b>Date:</b> <?= h($absence['date_absence']) ?></p>
            <p>
                <b>Étudiant:</b> <?= h($absence['nom']) ?> <?= h($absence['prenom']) ?> (<?= h($absence['matricule']) ?>)
                | <b>Filière:</b> <?= h($absence['filiere']) ?>
                | <b>Année:</b> <?= h($absence['annee']) ?>
            </p>
            <p>
                <b>Module:</b> <?= h($absence['module_intitule']) ?> (<?= h($absence['module_code']) ?>)
                | <b>Justifiée:</b>
                <?php if ((int)$absence['justifiee'] === 1): ?>
                    <span class="badge b-oui">Oui</span>
                <?php else: ?>
                    <span class="badge b-non">Non</span>
                <?php endif; ?>
            </p>
            <p><b>Motif:</b> <?= h($absence['motif'] ?: "-") ?></p>

            <p class="muted">
                Astuce : la cohérence Module ↔ Filière est vérifiée (le module doit appartenir à la filière de l’inscription).
            </p>
        </div>

    <?php elseif ($action === 'edit' && $editAbs): ?>
        <div class="card">
            <div class="topbar">
                <h2>✏ Modifier une absence</h2>
                <a class="btn btn-gray" href="absences.php">⬅ Retour</a>
            </div>

            <form method="post" action="absences.php?action=edit&id=<?= (int)$editAbs['id_absence'] ?>">
                <input type="hidden" name="id" value="<?= (int)$editAbs['id_absence'] ?>">

                <div class="row">
                    <div>
                        <label>Date absence *</label>
                        <input type="date" name="date_absence" value="<?= h($editAbs['date_absence']) ?>" required>
                    </div>
                    <div>
                        <label>Justifiée *</label>
                        <select name="justifiee">
                            <option value="1" <?= ((int)$editAbs['justifiee']===1)?'selected':'' ?>>Oui</option>
                            <option value="0" <?= ((int)$editAbs['justifiee']===0)?'selected':'' ?>>Non</option>
                        </select>
                    </div>
                </div>

                <label>Inscription (étudiant + filière + année) *</label>
                <select name="id_inscription" required>
                    <option value="">-- Choisir --</option>
                    <?php
                    // Rewind result set safely (on re-query for edit)
                    $insc2 = $conn->query("
                        SELECT i.id_inscription,
                               e.matricule, e.nom, e.prenom,
                               f.intitule AS filiere,
                               aa.libelle AS annee,
                               i.statut_inscription
                        FROM inscription i
                        JOIN etudiant e ON e.id_etudiant = i.id_etudiant
                        JOIN filiere f ON f.id_filiere = i.id_filiere
                        JOIN annee_academique aa ON aa.id_annee = i.id_annee
                        ORDER BY aa.date_debut DESC, f.intitule, e.nom, e.prenom
                    ");
                    while($i = $insc2->fetch_assoc()):
                        $sel = ((int)$editAbs['id_inscription'] === (int)$i['id_inscription']) ? 'selected' : '';
                    ?>
                        <option value="<?= (int)$i['id_inscription'] ?>" <?= $sel ?>>
                            #<?= (int)$i['id_inscription'] ?> — <?= h($i['nom']) ?> <?= h($i['prenom']) ?>
                            (<?= h($i['matricule']) ?>) — <?= h($i['filiere']) ?> — <?= h($i['annee']) ?> — <?= h($i['statut_inscription']) ?>
                        </option>
                    <?php endwhile; ?>
                </select>

                <label>Module *</label>
                <select name="id_module" required>
                    <option value="">-- Choisir --</option>
                    <?php
                    $mods2 = $conn->query("
                        SELECT m.id_module, m.code, m.intitule, f.intitule AS filiere
                        FROM module m
                        JOIN filiere f ON f.id_filiere = m.id_filiere
                        ORDER BY f.intitule, m.intitule
                    ");
                    while($m = $mods2->fetch_assoc()):
                        $sel = ((int)$editAbs['id_module'] === (int)$m['id_module']) ? 'selected' : '';
                    ?>
                        <option value="<?= (int)$m['id_module'] ?>" <?= $sel ?>>
                            <?= h($m['intitule']) ?> (<?= h($m['code']) ?>) — <?= h($m['filiere']) ?>
                        </option>
                    <?php endwhile; ?>
                </select>

                <label>Motif</label>
                <textarea name="motif" placeholder="Ex: Maladie, Convocation, ..."><?= h($editAbs['motif']) ?></textarea>

                <button type="submit" name="submit_edit">Enregistrer</button>
                <p class="muted">La cohérence Module ↔ Filière (via inscription) est contrôlée à la sauvegarde.</p>
            </form>
        </div>

    <?php else: ?>
        <div class="grid">
            <div class="card">
                <h2>➕ Ajouter une absence</h2>
                <form method="post" action="absences.php?action=add">
                    <div class="row">
                        <div>
                            <label>Date absence *</label>
                            <input type="date" name="date_absence" required>
                        </div>
                        <div>
                            <label>Justifiée *</label>
                            <select name="justifiee">
                                <option value="1">Oui</option>
                                <option value="0" selected>Non</option>
                            </select>
                        </div>
                    </div>

                    <label>Inscription (étudiant + filière + année) *</label>
                    <select name="id_inscription" required>
                        <option value="">-- Choisir --</option>
                        <?php while($i = $inscriptionsList->fetch_assoc()): ?>
                            <option value="<?= (int)$i['id_inscription'] ?>">
                                #<?= (int)$i['id_inscription'] ?> — <?= h($i['nom']) ?> <?= h($i['prenom']) ?>
                                (<?= h($i['matricule']) ?>) — <?= h($i['filiere']) ?> — <?= h($i['annee']) ?> — <?= h($i['statut_inscription']) ?>
                            </option>
                        <?php endwhile; ?>
                    </select>

                    <label>Module *</label>
                    <select name="id_module" required>
                        <option value="">-- Choisir --</option>
                        <?php while($m = $modules->fetch_assoc()): ?>
                            <option value="<?= (int)$m['id_module'] ?>">
                                <?= h($m['intitule']) ?> (<?= h($m['code']) ?>) — <?= h($m['filiere']) ?>
                            </option>
                        <?php endwhile; ?>
                    </select>

                    <label>Motif</label>
                    <textarea name="motif" placeholder="Ex: Maladie, Retard, ..."></textarea>

                    <button type="submit" name="submit_add">Ajouter</button>
                    <p class="muted">✅ Contrôle : le module doit appartenir à la filière de l’inscription.</p>
                </form>
            </div>

            <div class="card">
                <h2>🔍 Recherche & filtres</h2>
                <form method="get" action="absences.php">
                    <label>Recherche (étudiant, module, motif)</label>
                    <input name="q" value="<?= h($q) ?>" placeholder="Ex: ETU-2023..., Karim, ALGO1, Maladie...">

                    <div class="row">
                        <div>
                            <label>Justifiée</label>
                            <select name="justifiee">
                                <option value="" <?= ($justifiee==="")?'selected':'' ?>>Toutes</option>
                                <option value="1" <?= ($justifiee==="1")?'selected':'' ?>>Oui</option>
                                <option value="0" <?= ($justifiee==="0")?'selected':'' ?>>Non</option>
                            </select>
                        </div>
                        <div>
                            <label>Filière</label>
                            <select name="id_filiere">
                                <option value="">Toutes</option>
                                <?php
                                // re-query filieres for filter box (because cursor used earlier)
                                $fil2 = $conn->query("SELECT id_filiere, code, intitule FROM filiere ORDER BY intitule");
                                while($f = $fil2->fetch_assoc()):
                                ?>
                                    <option value="<?= (int)$f['id_filiere'] ?>" <?= ($id_filiere===(int)$f['id_filiere'])?'selected':'' ?>>
                                        <?= h($f['intitule']) ?> (<?= h($f['code']) ?>)
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                    </div>

                    <div class="row">
                        <div>
                            <label>Année académique</label>
                            <select name="id_annee">
                                <option value="">Toutes</option>
                                <?php
                                $an2 = $conn->query("SELECT id_annee, libelle FROM annee_academique ORDER BY date_debut DESC");
                                while($a = $an2->fetch_assoc()):
                                ?>
                                    <option value="<?= (int)$a['id_annee'] ?>" <?= ($id_annee===(int)$a['id_annee'])?'selected':'' ?>>
                                        <?= h($a['libelle']) ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div>
                            <label>Module</label>
                            <select name="id_module">
                                <option value="">Tous</option>
                                <?php
                                $modsF = $conn->query("
                                    SELECT m.id_module, m.code, m.intitule, f.intitule AS filiere
                                    FROM module m
                                    JOIN filiere f ON f.id_filiere = m.id_filiere
                                    ORDER BY f.intitule, m.intitule
                                ");
                                while($m = $modsF->fetch_assoc()):
                                ?>
                                    <option value="<?= (int)$m['id_module'] ?>" <?= ($id_module===(int)$m['id_module'])?'selected':'' ?>>
                                        <?= h($m['intitule']) ?> (<?= h($m['code']) ?>) — <?= h($m['filiere']) ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                    </div>

                    <div class="row">
                        <div>
                            <label>Date du</label>
                            <input type="date" name="date_from" value="<?= h($date_from) ?>">
                        </div>
                        <div>
                            <label>Date au</label>
                            <input type="date" name="date_to" value="<?= h($date_to) ?>">
                        </div>
                    </div>

                    <button type="submit">Appliquer</button>
                    <p class="muted">Filtres via JOIN (absence → inscription → étudiant/filière/année + module).</p>
                </form>
            </div>
        </div>

        <div class="card" style="margin-top:16px;">
            <div class="topbar">
                <h2>📋 Liste des absences</h2>
                <div class="muted">Total: <b><?= (int)$total ?></b></div>
            </div>

            <table>
                <tr>
                    <th>ID</th>
                    <th>Date</th>
                    <th>Étudiant</th>
                    <th>Filière</th>
                    <th>Année</th>
                    <th>Module</th>
                    <th>Justifiée</th>
                    <th>Motif</th>
                    <th>Actions</th>
                </tr>

                <?php while($a = $list->fetch_assoc()): ?>
                    <tr>
                        <td><?= (int)$a['id_absence'] ?></td>
                        <td><?= h($a['date_absence']) ?></td>
                        <td><?= h($a['nom']) ?> <?= h($a['prenom']) ?><br><span class="muted"><?= h($a['matricule']) ?></span></td>
                        <td><?= h($a['filiere']) ?></td>
                        <td><?= h($a['annee']) ?></td>
                        <td><?= h($a['module_intitule']) ?><br><span class="muted"><?= h($a['module_code']) ?></span></td>
                        <td>
                            <?php if ((int)$a['justifiee'] === 1): ?>
                                <span class="badge b-oui">Oui</span>
                            <?php else: ?>
                                <span class="badge b-non">Non</span>
                            <?php endif; ?>
                        </td>
                        <td><?= h($a['motif'] ?: '-') ?></td>
                        <td>
                            <a class="btn btn-dark" href="absences.php?<?= h(buildQuery(['action'=>'view','id'=>$a['id_absence']])) ?>">👁</a>
                            <a class="btn btn-gray" href="absences.php?<?= h(buildQuery(['action'=>'edit','id'=>$a['id_absence']])) ?>">✏</a>
                            <a class="btn btn-red"
                               href="absences.php?<?= h(buildQuery(['action'=>'delete','id'=>$a['id_absence']])) ?>"
                               onclick="return confirm('Supprimer cette absence ?');">🗑</a>
                        </td>
                    </tr>
                <?php endwhile; ?>
            </table>

            <div class="pagination">
                <span class="muted">Page <?= (int)$page ?> / <?= (int)$totalPages ?></span>
                <?php if ($page > 1): ?>
                    <a class="btn btn-gray" href="absences.php?<?= h(buildQuery(['page'=>$page-1])) ?>">◀</a>
                <?php endif; ?>
                <?php if ($page < $totalPages): ?>
                    <a class="btn btn-gray" href="absences.php?<?= h(buildQuery(['page'=>$page+1])) ?>">▶</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

</body>
</html>
