<?php
// enseignement.php — CRUD + recherche + filtres + détails + export + pagination
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once "db.php";

// ------------------------------
// Helpers
// ------------------------------
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function redirect($url = "enseignement.php") { header("Location: $url"); exit; }

$msg = "";
$err = "";

// ------------------------------
// Params
// ------------------------------
$action = $_GET['action'] ?? 'list';
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Recherche / filtres
$q = trim($_GET['q'] ?? "");                 // recherche libre (module/enseignant/semestre/filiere/annee)
$type = trim($_GET['type'] ?? "");           // CM/TD/TP
$id_module = isset($_GET['id_module']) && $_GET['id_module']!=="" ? (int)$_GET['id_module'] : null;
$id_enseignant = isset($_GET['id_enseignant']) && $_GET['id_enseignant']!=="" ? (int)$_GET['id_enseignant'] : null;
$id_semestre = isset($_GET['id_semestre']) && $_GET['id_semestre']!=="" ? (int)$_GET['id_semestre'] : null;
$id_filiere = isset($_GET['id_filiere']) && $_GET['id_filiere']!=="" ? (int)$_GET['id_filiere'] : null;
$id_annee = isset($_GET['id_annee']) && $_GET['id_annee']!=="" ? (int)$_GET['id_annee'] : null;

// Pagination
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

// ------------------------------
// EXPORT CSV
// ------------------------------
if ($action === 'export') {
    $where = [];
    $params = [];
    $types = "";

    // joins nécessaires
    if ($q !== "") {
        $where[] = "(
            m.code LIKE CONCAT('%', ?, '%')
            OR m.intitule LIKE CONCAT('%', ?, '%')
            OR e.nom LIKE CONCAT('%', ?, '%')
            OR e.prenom LIKE CONCAT('%', ?, '%')
            OR s.code LIKE CONCAT('%', ?, '%')
            OR a.libelle LIKE CONCAT('%', ?, '%')
            OR f.code LIKE CONCAT('%', ?, '%')
            OR f.intitule LIKE CONCAT('%', ?, '%')
        )";
        $params = array_merge($params, [$q,$q,$q,$q,$q,$q,$q,$q]);
        $types .= "ssssssss";
    }

    if ($type !== "") { $where[] = "ens.type = ?"; $params[] = $type; $types .= "s"; }
    if ($id_module !== null) { $where[] = "ens.id_module = ?"; $params[] = $id_module; $types .= "i"; }
    if ($id_enseignant !== null) { $where[] = "ens.id_enseignant = ?"; $params[] = $id_enseignant; $types .= "i"; }
    if ($id_semestre !== null) { $where[] = "ens.id_semestre = ?"; $params[] = $id_semestre; $types .= "i"; }
    if ($id_filiere !== null) { $where[] = "m.id_filiere = ?"; $params[] = $id_filiere; $types .= "i"; }
    if ($id_annee !== null) { $where[] = "s.id_annee = ?"; $params[] = $id_annee; $types .= "i"; }

    $whereSql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

    $sql = "
        SELECT
            ens.id_enseignement,
            ens.type,
            ens.volume_horaire,
            m.code AS module_code,
            m.intitule AS module_intitule,
            CONCAT(e.nom,' ',e.prenom) AS enseignant,
            s.code AS semestre_code,
            a.libelle AS annee_libelle,
            f.code AS filiere_code,
            f.intitule AS filiere_intitule
        FROM enseignement ens
        JOIN module m ON m.id_module = ens.id_module
        JOIN enseignant e ON e.id_enseignant = ens.id_enseignant
        JOIN semestre s ON s.id_semestre = ens.id_semestre
        JOIN annee_academique a ON a.id_annee = s.id_annee
        JOIN filiere f ON f.id_filiere = m.id_filiere
        $whereSql
        ORDER BY ens.id_enseignement DESC
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) { http_response_code(500); exit("Erreur SQL"); }
    if ($types !== "") $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="enseignements.csv"');

    $out = fopen('php://output', 'w');
    fputcsv($out, [
        "id_enseignement","type","volume_horaire",
        "module_code","module_intitule",
        "enseignant","semestre_code","annee_libelle",
        "filiere_code","filiere_intitule"
    ]);

    while ($row = $res->fetch_assoc()) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

// ------------------------------
// AJOUT (POST)
// ------------------------------
if ($action === 'add' && isset($_POST['submit_add'])) {
    $type_new = trim($_POST['type'] ?? "");
    $volume_horaire = (int)($_POST['volume_horaire'] ?? 0);
    $id_module_new = (int)($_POST['id_module'] ?? 0);
    $id_enseignant_new = (int)($_POST['id_enseignant'] ?? 0);
    $id_semestre_new = (int)($_POST['id_semestre'] ?? 0);

    if (!in_array($type_new, ["CM","TD","TP"], true)) {
        $err = "❌ Type invalide (CM/TD/TP).";
    } elseif ($volume_horaire <= 0) {
        $err = "❌ Volume horaire invalide.";
    } elseif ($id_module_new <= 0 || $id_enseignant_new <= 0 || $id_semestre_new <= 0) {
        $err = "❌ Champs obligatoires manquants (module/enseignant/semestre).";
    } else {
        // (bonus) empêcher doublon exact (même module + enseignant + semestre + type)
        $check = $conn->prepare("
            SELECT id_enseignement
            FROM enseignement
            WHERE type=? AND id_module=? AND id_enseignant=? AND id_semestre=?
        ");
        $check->bind_param("siii", $type_new, $id_module_new, $id_enseignant_new, $id_semestre_new);
        $check->execute();
        $dup = $check->get_result()->fetch_assoc();

        if ($dup) {
            $err = "❌ Cet enseignement existe déjà (même type + module + enseignant + semestre).";
        } else {
            $stmt = $conn->prepare("
                INSERT INTO enseignement (type, volume_horaire, id_module, id_enseignant, id_semestre)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("siiii", $type_new, $volume_horaire, $id_module_new, $id_enseignant_new, $id_semestre_new);

            if ($stmt->execute()) {
                redirect("enseignement.php?msg=add_ok");
            } else {
                $err = "❌ Erreur d'ajout : " . h($conn->error);
            }
        }
    }
}

// ------------------------------
// MODIFIER (POST)
// ------------------------------
if ($action === 'edit' && isset($_POST['submit_edit'])) {
    $id_post = (int)($_POST['id'] ?? 0);
    $type_new = trim($_POST['type'] ?? "");
    $volume_horaire = (int)($_POST['volume_horaire'] ?? 0);
    $id_module_new = (int)($_POST['id_module'] ?? 0);
    $id_enseignant_new = (int)($_POST['id_enseignant'] ?? 0);
    $id_semestre_new = (int)($_POST['id_semestre'] ?? 0);

    if ($id_post <= 0) {
        $err = "❌ ID invalide.";
    } elseif (!in_array($type_new, ["CM","TD","TP"], true)) {
        $err = "❌ Type invalide (CM/TD/TP).";
    } elseif ($volume_horaire <= 0) {
        $err = "❌ Volume horaire invalide.";
    } elseif ($id_module_new <= 0 || $id_enseignant_new <= 0 || $id_semestre_new <= 0) {
        $err = "❌ Champs obligatoires manquants (module/enseignant/semestre).";
    } else {
        // éviter doublon exact (sauf lui-même)
        $check = $conn->prepare("
            SELECT id_enseignement
            FROM enseignement
            WHERE type=? AND id_module=? AND id_enseignant=? AND id_semestre=? AND id_enseignement<>?
        ");
        $check->bind_param("siiii", $type_new, $id_module_new, $id_enseignant_new, $id_semestre_new, $id_post);
        $check->execute();
        $dup = $check->get_result()->fetch_assoc();

        if ($dup) {
            $err = "❌ Conflit : un enseignement identique existe déjà.";
        } else {
            $stmt = $conn->prepare("
                UPDATE enseignement
                SET type=?, volume_horaire=?, id_module=?, id_enseignant=?, id_semestre=?
                WHERE id_enseignement=?
            ");
            $stmt->bind_param("siiiii", $type_new, $volume_horaire, $id_module_new, $id_enseignant_new, $id_semestre_new, $id_post);

            if ($stmt->execute()) {
                redirect("enseignement.php?msg=edit_ok");
            } else {
                $err = "❌ Erreur de modification : " . h($conn->error);
            }
        }
    }
}

// ------------------------------
// SUPPRIMER (GET)
// ------------------------------
if ($action === 'delete' && $id > 0) {
    $stmt = $conn->prepare("DELETE FROM enseignement WHERE id_enseignement=?");
    $stmt->bind_param("i", $id);

    if ($stmt->execute()) {
        redirect("enseignement.php?msg=del_ok");
    } else {
        $err = "❌ Erreur de suppression : " . h($conn->error);
    }
}

// ------------------------------
// Messages rapides
// ------------------------------
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'add_ok') $msg = "✅ Enseignement ajouté avec succès.";
    if ($_GET['msg'] === 'edit_ok') $msg = "✅ Enseignement modifié avec succès.";
    if ($_GET['msg'] === 'del_ok') $msg = "✅ Enseignement supprimé.";
}

// ------------------------------
// Données pour listes déroulantes (filtres / formulaires)
// ------------------------------
$modules = $conn->query("
    SELECT m.id_module, m.code, m.intitule, f.code AS fil_code
    FROM module m
    JOIN filiere f ON f.id_filiere = m.id_filiere
    ORDER BY f.intitule, m.intitule
");

$enseignants = $conn->query("
    SELECT id_enseignant, nom, prenom, grade, statut
    FROM enseignant
    ORDER BY nom, prenom
");

$annees = $conn->query("SELECT id_annee, libelle FROM annee_academique ORDER BY date_debut DESC");

$semestres = $conn->query("
    SELECT s.id_semestre, s.code, s.ordre, a.libelle AS annee_libelle
    FROM semestre s
    JOIN annee_academique a ON a.id_annee = s.id_annee
    ORDER BY a.date_debut DESC, s.ordre ASC
");

$filieres = $conn->query("SELECT id_filiere, code, intitule FROM filiere ORDER BY intitule");

// ------------------------------
// VIEW: Détails enseignement
// ------------------------------
$ensRow = null;
if ($action === 'view' && $id > 0) {
    $stmt = $conn->prepare("
        SELECT
            ens.*,
            m.code AS module_code, m.intitule AS module_intitule,
            f.code AS filiere_code, f.intitule AS filiere_intitule,
            e.nom AS ens_nom, e.prenom AS ens_prenom, e.grade, e.specialite, e.statut AS ens_statut,
            s.code AS semestre_code, s.ordre, s.date_debut, s.date_fin,
            a.libelle AS annee_libelle
        FROM enseignement ens
        JOIN module m ON m.id_module = ens.id_module
        JOIN filiere f ON f.id_filiere = m.id_filiere
        JOIN enseignant e ON e.id_enseignant = ens.id_enseignant
        JOIN semestre s ON s.id_semestre = ens.id_semestre
        JOIN annee_academique a ON a.id_annee = s.id_annee
        WHERE ens.id_enseignement=?
    ");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $ensRow = $stmt->get_result()->fetch_assoc();
}

// ------------------------------
// VIEW: Edit load
// ------------------------------
$editRow = null;
if ($action === 'edit' && $id > 0 && !isset($_POST['submit_edit'])) {
    $stmt = $conn->prepare("SELECT * FROM enseignement WHERE id_enseignement=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $editRow = $stmt->get_result()->fetch_assoc();
}

// ------------------------------
// LIST: récup liste + total (filtres)
// ------------------------------
$where = [];
$params = [];
$types = "";

if ($q !== "") {
    $where[] = "(
        m.code LIKE CONCAT('%', ?, '%')
        OR m.intitule LIKE CONCAT('%', ?, '%')
        OR e.nom LIKE CONCAT('%', ?, '%')
        OR e.prenom LIKE CONCAT('%', ?, '%')
        OR s.code LIKE CONCAT('%', ?, '%')
        OR a.libelle LIKE CONCAT('%', ?, '%')
        OR f.code LIKE CONCAT('%', ?, '%')
        OR f.intitule LIKE CONCAT('%', ?, '%')
    )";
    $params = array_merge($params, [$q,$q,$q,$q,$q,$q,$q,$q]);
    $types .= "ssssssss";
}
if ($type !== "") { $where[] = "ens.type = ?"; $params[] = $type; $types .= "s"; }
if ($id_module !== null) { $where[] = "ens.id_module = ?"; $params[] = $id_module; $types .= "i"; }
if ($id_enseignant !== null) { $where[] = "ens.id_enseignant = ?"; $params[] = $id_enseignant; $types .= "i"; }
if ($id_semestre !== null) { $where[] = "ens.id_semestre = ?"; $params[] = $id_semestre; $types .= "i"; }
if ($id_filiere !== null) { $where[] = "m.id_filiere = ?"; $params[] = $id_filiere; $types .= "i"; }
if ($id_annee !== null) { $where[] = "s.id_annee = ?"; $params[] = $id_annee; $types .= "i"; }

$whereSql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

// total
$sqlCount = "
    SELECT COUNT(*) AS total
    FROM enseignement ens
    JOIN module m ON m.id_module = ens.id_module
    JOIN enseignant e ON e.id_enseignant = ens.id_enseignant
    JOIN semestre s ON s.id_semestre = ens.id_semestre
    JOIN annee_academique a ON a.id_annee = s.id_annee
    JOIN filiere f ON f.id_filiere = m.id_filiere
    $whereSql
";
$stmtC = $conn->prepare($sqlCount);
if ($types !== "") $stmtC->bind_param($types, ...$params);
$stmtC->execute();
$total = (int)($stmtC->get_result()->fetch_assoc()['total'] ?? 0);
$totalPages = max(1, (int)ceil($total / $perPage));

// liste
$sqlList = "
    SELECT
        ens.id_enseignement,
        ens.type,
        ens.volume_horaire,
        m.code AS module_code,
        m.intitule AS module_intitule,
        CONCAT(e.nom,' ',e.prenom) AS enseignant,
        s.code AS semestre_code,
        a.libelle AS annee_libelle,
        f.code AS filiere_code
    FROM enseignement ens
    JOIN module m ON m.id_module = ens.id_module
    JOIN enseignant e ON e.id_enseignant = ens.id_enseignant
    JOIN semestre s ON s.id_semestre = ens.id_semestre
    JOIN annee_academique a ON a.id_annee = s.id_annee
    JOIN filiere f ON f.id_filiere = m.id_filiere
    $whereSql
    ORDER BY ens.id_enseignement DESC
    LIMIT ? OFFSET ?
";
$stmtL = $conn->prepare($sqlList);
if (!$stmtL) { $err = "❌ Erreur SQL : " . h($conn->error); }

$typesList = $types . "ii";
$paramsList = array_merge($params, [$perPage, $offset]);
$stmtL->bind_param($typesList, ...$paramsList);
$stmtL->execute();
$list = $stmtL->get_result();

// garder les filtres dans les liens
function buildQuery($overrides = []) {
    $base = $_GET;
    foreach ($overrides as $k=>$v) {
        if ($v === null) unset($base[$k]);
        else $base[$k] = $v;
    }
    return http_build_query($base);
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>Gestion des enseignements</title>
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
    input,select{width:100%;padding:9px;border:1px solid #ddd;border-radius:8px;margin-top:6px;margin-bottom:10px}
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
    .b-cm{background:#eef2ff;color:#3730a3}
    .b-td{background:#e8fff2;color:#0f7a3a}
    .b-tp{background:#fff3e6;color:#9a4d00}
    .muted{color:#6b7280;font-size:13px}
</style>
</head>
<body>

<div class="nav">
    <a href="index.php">🏠 Accueil</a>
    <a href="enseignement.php">📚 Enseignements</a>
    <a class="btn btn-gray" href="enseignement.php?<?= h(buildQuery(['action'=>'export'])) ?>">⬇ Export CSV</a>
</div>

<div class="wrap">
    <h1>Gestion des enseignements</h1>

    <?php if ($msg): ?><div class="msg ok"><?= h($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="msg bad"><?= h($err) ?></div><?php endif; ?>

    <?php if ($action === 'view' && $ensRow): ?>
        <div class="card">
            <div class="topbar">
                <h2>📌 Détails enseignement</h2>
                <div>
                    <a class="btn btn-dark" href="enseignement.php?<?= h(buildQuery(['action'=>'edit','id'=>$ensRow['id_enseignement']])) ?>">✏ Modifier</a>
                    <a class="btn btn-gray" href="enseignement.php">⬅ Retour</a>
                </div>
            </div>

            <p><b>ID:</b> <?= (int)$ensRow['id_enseignement'] ?> |
               <b>Type:</b>
               <?php if ($ensRow['type']==='CM'): ?><span class="badge b-cm">CM</span>
               <?php elseif ($ensRow['type']==='TD'): ?><span class="badge b-td">TD</span>
               <?php else: ?><span class="badge b-tp">TP</span><?php endif; ?>
               | <b>Volume:</b> <?= (int)$ensRow['volume_horaire'] ?> h
            </p>

            <h2>📦 Module</h2>
            <p><b><?= h($ensRow['module_intitule']) ?></b> (<?= h($ensRow['module_code']) ?>) —
               Filière: <?= h($ensRow['filiere_intitule']) ?> (<?= h($ensRow['filiere_code']) ?>)
            </p>

            <h2>👨‍🏫 Enseignant</h2>
            <p><b><?= h($ensRow['ens_nom']) ?> <?= h($ensRow['ens_prenom']) ?></b>
               <?php if ($ensRow['grade']): ?> — <?= h($ensRow['grade']) ?><?php endif; ?>
               <?php if ($ensRow['specialite']): ?> — <?= h($ensRow['specialite']) ?><?php endif; ?>
               <span class="muted">[<?= h($ensRow['ens_statut']) ?>]</span>
            </p>

            <h2>🗓 Semestre</h2>
            <p>Semestre: <b><?= h($ensRow['semestre_code']) ?></b> (ordre <?= (int)$ensRow['ordre'] ?>),
               Année: <b><?= h($ensRow['annee_libelle']) ?></b><br>
               <span class="muted">Du <?= h($ensRow['date_debut']) ?> au <?= h($ensRow['date_fin']) ?></span>
            </p>
        </div>

    <?php elseif ($action === 'edit' && $editRow): ?>
        <div class="card">
            <div class="topbar">
                <h2>✏ Modifier enseignement</h2>
                <a class="btn btn-gray" href="enseignement.php">⬅ Retour</a>
            </div>

            <form method="post" action="enseignement.php?action=edit&id=<?= (int)$editRow['id_enseignement'] ?>">
                <input type="hidden" name="id" value="<?= (int)$editRow['id_enseignement'] ?>">

                <div class="row">
                    <div>
                        <label>Type *</label>
                        <select name="type" required>
                            <option <?= $editRow['type']==='CM'?'selected':'' ?>>CM</option>
                            <option <?= $editRow['type']==='TD'?'selected':'' ?>>TD</option>
                            <option <?= $editRow['type']==='TP'?'selected':'' ?>>TP</option>
                        </select>
                    </div>
                    <div>
                        <label>Volume horaire (h) *</label>
                        <input type="number" min="1" name="volume_horaire" value="<?= (int)$editRow['volume_horaire'] ?>" required>
                    </div>
                </div>

                <div class="row">
                    <div>
                        <label>Module *</label>
                        <select name="id_module" required>
                            <?php
                            // recharger modules pour le select
                            $modules2 = $conn->query("
                                SELECT m.id_module, m.code, m.intitule, f.code AS fil_code
                                FROM module m
                                JOIN filiere f ON f.id_filiere = m.id_filiere
                                ORDER BY f.intitule, m.intitule
                            ");
                            while($m = $modules2->fetch_assoc()):
                            ?>
                                <option value="<?= (int)$m['id_module'] ?>" <?= ((int)$editRow['id_module']===(int)$m['id_module'])?'selected':'' ?>>
                                    <?= h($m['intitule']) ?> (<?= h($m['code']) ?>) — <?= h($m['fil_code']) ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div>
                        <label>Enseignant *</label>
                        <select name="id_enseignant" required>
                            <?php
                            $enseignants2 = $conn->query("SELECT id_enseignant, nom, prenom, grade, statut FROM enseignant ORDER BY nom, prenom");
                            while($e = $enseignants2->fetch_assoc()):
                            ?>
                                <option value="<?= (int)$e['id_enseignant'] ?>" <?= ((int)$editRow['id_enseignant']===(int)$e['id_enseignant'])?'selected':'' ?>>
                                    <?= h($e['nom']) ?> <?= h($e['prenom']) ?><?= $e['grade'] ? " — ".h($e['grade']) : "" ?> (<?= h($e['statut']) ?>)
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                </div>

                <label>Semestre *</label>
                <select name="id_semestre" required>
                    <?php
                    $semestres2 = $conn->query("
                        SELECT s.id_semestre, s.code, s.ordre, a.libelle AS annee_libelle
                        FROM semestre s
                        JOIN annee_academique a ON a.id_annee = s.id_annee
                        ORDER BY a.date_debut DESC, s.ordre ASC
                    ");
                    while($s = $semestres2->fetch_assoc()):
                    ?>
                        <option value="<?= (int)$s['id_semestre'] ?>" <?= ((int)$editRow['id_semestre']===(int)$s['id_semestre'])?'selected':'' ?>>
                            <?= h($s['annee_libelle']) ?> — <?= h($s['code']) ?> (ordre <?= (int)$s['ordre'] ?>)
                        </option>
                    <?php endwhile; ?>
                </select>

                <button type="submit" name="submit_edit">Enregistrer</button>
                <p class="muted">Un doublon (même type + module + enseignant + semestre) est refusé.</p>
            </form>
        </div>

    <?php else: ?>
        <div class="grid">
            <div class="card">
                <h2>➕ Ajouter un enseignement</h2>
                <form method="post" action="enseignement.php?action=add">
                    <div class="row">
                        <div>
                            <label>Type *</label>
                            <select name="type" required>
                                <option>CM</option>
                                <option>TD</option>
                                <option>TP</option>
                            </select>
                        </div>
                        <div>
                            <label>Volume horaire (h) *</label>
                            <input type="number" min="1" name="volume_horaire" required>
                        </div>
                    </div>

                    <div class="row">
                        <div>
                            <label>Module *</label>
                            <select name="id_module" required>
                                <option value="">-- choisir --</option>
                                <?php while($m = $modules->fetch_assoc()): ?>
                                    <option value="<?= (int)$m['id_module'] ?>">
                                        <?= h($m['intitule']) ?> (<?= h($m['code']) ?>) — <?= h($m['fil_code']) ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div>
                            <label>Enseignant *</label>
                            <select name="id_enseignant" required>
                                <option value="">-- choisir --</option>
                                <?php while($e = $enseignants->fetch_assoc()): ?>
                                    <option value="<?= (int)$e['id_enseignant'] ?>">
                                        <?= h($e['nom']) ?> <?= h($e['prenom']) ?><?= $e['grade'] ? " — ".h($e['grade']) : "" ?> (<?= h($e['statut']) ?>)
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                    </div>

                    <label>Semestre *</label>
                    <select name="id_semestre" required>
                        <option value="">-- choisir --</option>
                        <?php while($s = $semestres->fetch_assoc()): ?>
                            <option value="<?= (int)$s['id_semestre'] ?>">
                                <?= h($s['annee_libelle']) ?> — <?= h($s['code']) ?> (ordre <?= (int)$s['ordre'] ?>)
                            </option>
                        <?php endwhile; ?>
                    </select>

                    <button type="submit" name="submit_add">Ajouter</button>
                    <p class="muted">Un doublon (même type + module + enseignant + semestre) est refusé.</p>
                </form>
            </div>

            <div class="card">
                <h2>🔍 Recherche & filtres</h2>
                <form method="get" action="enseignement.php">
                    <label>Recherche (module, enseignant, semestre, année, filière)</label>
                    <input name="q" value="<?= h($q) ?>" placeholder="Ex: ALGO1, Bennani, S1, 2024-2025, INF-L3...">

                    <div class="row">
                        <div>
                            <label>Type</label>
                            <select name="type">
                                <option value="">Tous</option>
                                <option <?= $type==='CM'?'selected':'' ?>>CM</option>
                                <option <?= $type==='TD'?'selected':'' ?>>TD</option>
                                <option <?= $type==='TP'?'selected':'' ?>>TP</option>
                            </select>
                        </div>
                        <div>
                            <label>Filière</label>
                            <select name="id_filiere">
                                <option value="">Toutes</option>
                                <?php while($f = $filieres->fetch_assoc()): ?>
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
                                $annees2 = $conn->query("SELECT id_annee, libelle FROM annee_academique ORDER BY date_debut DESC");
                                while($a = $annees2->fetch_assoc()):
                                ?>
                                    <option value="<?= (int)$a['id_annee'] ?>" <?= ($id_annee===(int)$a['id_annee'])?'selected':'' ?>>
                                        <?= h($a['libelle']) ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div>
                            <label>Semestre</label>
                            <select name="id_semestre">
                                <option value="">Tous</option>
                                <?php
                                $semestres3 = $conn->query("
                                    SELECT s.id_semestre, s.code, s.ordre, a.libelle AS annee_libelle
                                    FROM semestre s
                                    JOIN annee_academique a ON a.id_annee = s.id_annee
                                    ORDER BY a.date_debut DESC, s.ordre ASC
                                ");
                                while($s = $semestres3->fetch_assoc()):
                                ?>
                                    <option value="<?= (int)$s['id_semestre'] ?>" <?= ($id_semestre===(int)$s['id_semestre'])?'selected':'' ?>>
                                        <?= h($s['annee_libelle']) ?> — <?= h($s['code']) ?> (ordre <?= (int)$s['ordre'] ?>)
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                    </div>

                    <div class="row">
                        <div>
                            <label>Module</label>
                            <select name="id_module">
                                <option value="">Tous</option>
                                <?php
                                $modules3 = $conn->query("
                                    SELECT m.id_module, m.code, m.intitule, f.code AS fil_code
                                    FROM module m
                                    JOIN filiere f ON f.id_filiere = m.id_filiere
                                    ORDER BY f.intitule, m.intitule
                                ");
                                while($m = $modules3->fetch_assoc()):
                                ?>
                                    <option value="<?= (int)$m['id_module'] ?>" <?= ($id_module===(int)$m['id_module'])?'selected':'' ?>>
                                        <?= h($m['intitule']) ?> (<?= h($m['code']) ?>) — <?= h($m['fil_code']) ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div>
                            <label>Enseignant</label>
                            <select name="id_enseignant">
                                <option value="">Tous</option>
                                <?php
                                $enseignants3 = $conn->query("SELECT id_enseignant, nom, prenom, grade FROM enseignant ORDER BY nom, prenom");
                                while($e = $enseignants3->fetch_assoc()):
                                ?>
                                    <option value="<?= (int)$e['id_enseignant'] ?>" <?= ($id_enseignant===(int)$e['id_enseignant'])?'selected':'' ?>>
                                        <?= h($e['nom']) ?> <?= h($e['prenom']) ?><?= $e['grade'] ? " — ".h($e['grade']) : "" ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                    </div>

                    <button type="submit">Appliquer</button>
                    <p class="muted">Les filtres passent par les jointures module/filière et semestre/année.</p>
                </form>
            </div>
        </div>

        <div class="card" style="margin-top:16px;">
            <div class="topbar">
                <h2>📋 Liste des enseignements</h2>
                <div class="muted">Total: <b><?= (int)$total ?></b></div>
            </div>

            <table>
                <tr>
                    <th>ID</th><th>Type</th><th>Volume</th>
                    <th>Module</th><th>Enseignant</th>
                    <th>Semestre</th><th>Année</th><th>Filière</th>
                    <th>Actions</th>
                </tr>

                <?php while($r = $list->fetch_assoc()): ?>
                    <tr>
                        <td><?= (int)$r['id_enseignement'] ?></td>
                        <td>
                            <?php if ($r['type']==='CM'): ?><span class="badge b-cm">CM</span>
                            <?php elseif ($r['type']==='TD'): ?><span class="badge b-td">TD</span>
                            <?php else: ?><span class="badge b-tp">TP</span><?php endif; ?>
                        </td>
                        <td><?= (int)$r['volume_horaire'] ?> h</td>
                        <td><?= h($r['module_intitule']) ?> <span class="muted">(<?= h($r['module_code']) ?>)</span></td>
                        <td><?= h($r['enseignant']) ?></td>
                        <td><?= h($r['semestre_code']) ?></td>
                        <td><?= h($r['annee_libelle']) ?></td>
                        <td><?= h($r['filiere_code']) ?></td>
                        <td>
                            <a class="btn btn-dark" href="enseignement.php?<?= h(buildQuery(['action'=>'view','id'=>$r['id_enseignement']])) ?>">👁</a>
                            <a class="btn btn-gray" href="enseignement.php?<?= h(buildQuery(['action'=>'edit','id'=>$r['id_enseignement']])) ?>">✏</a>
                            <a class="btn btn-red"
                               href="enseignement.php?<?= h(buildQuery(['action'=>'delete','id'=>$r['id_enseignement']])) ?>"
                               onclick="return confirm('Supprimer cet enseignement ?');">🗑</a>
                        </td>
                    </tr>
                <?php endwhile; ?>
            </table>

            <div class="pagination">
                <span class="muted">Page <?= (int)$page ?> / <?= (int)$totalPages ?></span>
                <?php if ($page > 1): ?>
                    <a class="btn btn-gray" href="enseignement.php?<?= h(buildQuery(['page'=>$page-1])) ?>">◀</a>
                <?php endif; ?>
                <?php if ($page < $totalPages): ?>
                    <a class="btn btn-gray" href="enseignement.php?<?= h(buildQuery(['page'=>$page+1])) ?>">▶</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

</body>
</html>
