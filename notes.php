<?php
// notes.php — CRUD + recherche + filtres + détails + export + pagination
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once "db.php";

// ------------------------------
// Helpers
// ------------------------------
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function redirect($url = "notes.php") {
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

// Recherche & filtres
$q = trim($_GET['q'] ?? "");                 // recherche globale (étudiant/module)
$type = trim($_GET['type'] ?? "");           // Examen / Controle / ...
$session = trim($_GET['session'] ?? "");     // Normale / Rattrapage / ...
$id_filiere = isset($_GET['id_filiere']) && $_GET['id_filiere'] !== "" ? (int)$_GET['id_filiere'] : null;
$id_annee = isset($_GET['id_annee']) && $_GET['id_annee'] !== "" ? (int)$_GET['id_annee'] : null;
$id_module = isset($_GET['id_module']) && $_GET['id_module'] !== "" ? (int)$_GET['id_module'] : null;
$id_inscription = isset($_GET['id_inscription']) && $_GET['id_inscription'] !== "" ? (int)$_GET['id_inscription'] : null;

$min_val = ($_GET['min_val'] ?? "") !== "" ? (float)$_GET['min_val'] : null;
$max_val = ($_GET['max_val'] ?? "") !== "" ? (float)$_GET['max_val'] : null;

// Pagination
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

// Helper pour garder filtres dans les liens
function buildQuery($overrides = []) {
    $base = $_GET;
    foreach ($overrides as $k=>$v) {
        if ($v === null) unset($base[$k]);
        else $base[$k] = $v;
    }
    return http_build_query($base);
}

// ------------------------------
// EXPORT CSV (bonus)
// ------------------------------
if ($action === 'export') {

    $where = [];
    $params = [];
    $types = "";

    // Jointures pour recherche et filtres
    if ($q !== "") {
        $where[] = "(
            e.matricule LIKE CONCAT('%', ?, '%')
            OR e.cne LIKE CONCAT('%', ?, '%')
            OR e.cni LIKE CONCAT('%', ?, '%')
            OR e.nom LIKE CONCAT('%', ?, '%')
            OR e.prenom LIKE CONCAT('%', ?, '%')
            OR m.code LIKE CONCAT('%', ?, '%')
            OR m.intitule LIKE CONCAT('%', ?, '%')
        )";
        $params = array_merge($params, [$q,$q,$q,$q,$q,$q,$q]);
        $types .= "sssssss";
    }
    if ($type !== "") { $where[] = "n.type = ?"; $params[] = $type; $types .= "s"; }
    if ($session !== "") { $where[] = "n.session = ?"; $params[] = $session; $types .= "s"; }
    if ($id_filiere !== null) { $where[] = "i.id_filiere = ?"; $params[] = $id_filiere; $types .= "i"; }
    if ($id_annee !== null) { $where[] = "i.id_annee = ?"; $params[] = $id_annee; $types .= "i"; }
    if ($id_module !== null) { $where[] = "n.id_module = ?"; $params[] = $id_module; $types .= "i"; }
    if ($id_inscription !== null) { $where[] = "n.id_inscription = ?"; $params[] = $id_inscription; $types .= "i"; }

    if ($min_val !== null) { $where[] = "n.valeur >= ?"; $params[] = $min_val; $types .= "d"; }
    if ($max_val !== null) { $where[] = "n.valeur <= ?"; $params[] = $max_val; $types .= "d"; }

    $whereSql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

    $sql = "
        SELECT
            n.id_note,
            n.valeur,
            n.type,
            n.session,
            n.id_inscription,
            n.id_module,
            e.matricule,
            e.nom,
            e.prenom,
            f.intitule AS filiere,
            a.libelle AS annee,
            m.code AS module_code,
            m.intitule AS module_intitule
        FROM note n
        JOIN inscription i ON i.id_inscription = n.id_inscription
        JOIN etudiant e ON e.id_etudiant = i.id_etudiant
        JOIN filiere f ON f.id_filiere = i.id_filiere
        JOIN annee_academique a ON a.id_annee = i.id_annee
        JOIN module m ON m.id_module = n.id_module
        $whereSql
        ORDER BY n.id_note DESC
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) { http_response_code(500); exit("Erreur SQL"); }
    if ($types !== "") $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="notes.csv"');

    $out = fopen('php://output', 'w');
    fputcsv($out, [
        "id_note","valeur","type","session","id_inscription","id_module",
        "matricule","nom","prenom","filiere","annee","module_code","module_intitule"
    ]);

    while ($row = $res->fetch_assoc()) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

// ------------------------------
// AJOUT note (POST)
// ------------------------------
if ($action === 'add' && isset($_POST['submit_add'])) {
    $valeur = trim($_POST['valeur'] ?? "");
    $type_new = trim($_POST['type'] ?? "");
    $session_new = trim($_POST['session'] ?? "");
    $id_insc_new = (int)($_POST['id_inscription'] ?? 0);
    $id_mod_new = (int)($_POST['id_module'] ?? 0);

    // Validations
    if ($valeur === "" || $type_new === "" || $session_new === "" || $id_insc_new <= 0 || $id_mod_new <= 0) {
        $err = "❌ Champs obligatoires manquants.";
    } else {
        $val = (float)$valeur;
        if ($val < 0 || $val > 20) {
            $err = "❌ La valeur doit être entre 0 et 20.";
        } else {
            // (Bonus) éviter doublon exact pour même (inscription, module, type, session)
            $check = $conn->prepare("
                SELECT id_note
                FROM note
                WHERE id_inscription=? AND id_module=? AND type=? AND session=?
                LIMIT 1
            ");
            $check->bind_param("iiss", $id_insc_new, $id_mod_new, $type_new, $session_new);
            $check->execute();
            $dup = $check->get_result()->fetch_assoc();

            if ($dup) {
                $err = "❌ Cette note existe déjà (même inscription + module + type + session).";
            } else {
                $stmt = $conn->prepare("
                    INSERT INTO note (valeur, type, session, id_inscription, id_module)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->bind_param("dssii", $val, $type_new, $session_new, $id_insc_new, $id_mod_new);
                if ($stmt->execute()) {
                    redirect("notes.php?msg=add_ok");
                } else {
                    $err = "❌ Erreur d'ajout : " . h($conn->error);
                }
            }
        }
    }
}

// ------------------------------
// MODIFIER note (POST)
// Autorisé: valeur / type / session / inscription / module (tu peux limiter si tu veux)
// ------------------------------
if ($action === 'edit' && isset($_POST['submit_edit'])) {
    $id_post = (int)($_POST['id'] ?? 0);
    $valeur = trim($_POST['valeur'] ?? "");
    $type_new = trim($_POST['type'] ?? "");
    $session_new = trim($_POST['session'] ?? "");
    $id_insc_new = (int)($_POST['id_inscription'] ?? 0);
    $id_mod_new = (int)($_POST['id_module'] ?? 0);

    if ($id_post <= 0 || $valeur === "" || $type_new === "" || $session_new === "" || $id_insc_new <= 0 || $id_mod_new <= 0) {
        $err = "❌ Champs obligatoires manquants.";
    } else {
        $val = (float)$valeur;
        if ($val < 0 || $val > 20) {
            $err = "❌ La valeur doit être entre 0 et 20.";
        } else {
            // éviter doublon exact avec autre id_note
            $check = $conn->prepare("
                SELECT id_note
                FROM note
                WHERE id_inscription=? AND id_module=? AND type=? AND session=? AND id_note<>?
                LIMIT 1
            ");
            $check->bind_param("iissi", $id_insc_new, $id_mod_new, $type_new, $session_new, $id_post);
            $check->execute();
            $dup = $check->get_result()->fetch_assoc();

            if ($dup) {
                $err = "❌ Conflit: une autre note existe déjà (même inscription + module + type + session).";
            } else {
                $stmt = $conn->prepare("
                    UPDATE note
                    SET valeur=?, type=?, session=?, id_inscription=?, id_module=?
                    WHERE id_note=?
                ");
                $stmt->bind_param("dssiis", $val, $type_new, $session_new, $id_insc_new, $id_mod_new, $id_post);
                // petite correction type: id_note est int => on rebinde correctement
                // (on refait proprement)
                $stmt = $conn->prepare("
                    UPDATE note
                    SET valeur=?, type=?, session=?, id_inscription=?, id_module=?
                    WHERE id_note=?
                ");
                $stmt->bind_param("dssiii", $val, $type_new, $session_new, $id_insc_new, $id_mod_new, $id_post);

                if ($stmt->execute()) {
                    redirect("notes.php?msg=edit_ok");
                } else {
                    $err = "❌ Erreur de modification : " . h($conn->error);
                }
            }
        }
    }
}

// ------------------------------
// SUPPRIMER note (GET)
// ------------------------------
if ($action === 'delete' && $id > 0) {
    $stmt = $conn->prepare("DELETE FROM note WHERE id_note=?");
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) {
        redirect("notes.php?msg=del_ok");
    } else {
        $err = "❌ Erreur de suppression : " . h($conn->error);
    }
}

// ------------------------------
// Messages rapides
// ------------------------------
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'add_ok') $msg = "✅ Note ajoutée avec succès.";
    if ($_GET['msg'] === 'edit_ok') $msg = "✅ Note modifiée avec succès.";
    if ($_GET['msg'] === 'del_ok') $msg = "✅ Note supprimée.";
}

// ------------------------------
// Données pour listes déroulantes (filière / année / module / inscription)
// ------------------------------
$filieres = $conn->query("SELECT id_filiere, code, intitule FROM filiere ORDER BY intitule");
$annees = $conn->query("SELECT id_annee, libelle FROM annee_academique ORDER BY date_debut DESC");
$modules = $conn->query("SELECT id_module, code, intitule FROM module ORDER BY intitule");

// Inscriptions: on affiche inscription + étudiant + filière + année
$inscSql = "
    SELECT
        i.id_inscription,
        i.statut_inscription,
        i.date_inscription,
        e.matricule, e.nom, e.prenom,
        f.code AS fil_code, f.intitule AS fil_intitule,
        a.libelle AS annee_libelle
    FROM inscription i
    JOIN etudiant e ON e.id_etudiant = i.id_etudiant
    JOIN filiere f ON f.id_filiere = i.id_filiere
    JOIN annee_academique a ON a.id_annee = i.id_annee
    ORDER BY a.date_debut DESC, i.id_inscription DESC
";
$inscriptionsList = $conn->query($inscSql);

// ------------------------------
// VIEW: Détails note
// ------------------------------
$note = null;
if ($action === 'view' && $id > 0) {
    $stmt = $conn->prepare("
        SELECT
            n.*,
            e.matricule, e.nom AS etu_nom, e.prenom AS etu_prenom,
            f.intitule AS filiere, f.code AS fil_code,
            a.libelle AS annee,
            m.code AS module_code, m.intitule AS module_intitule,
            i.statut_inscription, i.date_inscription
        FROM note n
        JOIN inscription i ON i.id_inscription = n.id_inscription
        JOIN etudiant e ON e.id_etudiant = i.id_etudiant
        JOIN filiere f ON f.id_filiere = i.id_filiere
        JOIN annee_academique a ON a.id_annee = i.id_annee
        JOIN module m ON m.id_module = n.id_module
        WHERE n.id_note=?
    ");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $note = $stmt->get_result()->fetch_assoc();
}

// ------------------------------
// VIEW: Edit load note
// ------------------------------
$editNote = null;
if ($action === 'edit' && $id > 0 && !isset($_POST['submit_edit'])) {
    $stmt = $conn->prepare("
        SELECT
            n.*,
            e.matricule, e.nom AS etu_nom, e.prenom AS etu_prenom,
            m.code AS module_code, m.intitule AS module_intitule
        FROM note n
        JOIN inscription i ON i.id_inscription = n.id_inscription
        JOIN etudiant e ON e.id_etudiant = i.id_etudiant
        JOIN module m ON m.id_module = n.id_module
        WHERE n.id_note=?
    ");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $editNote = $stmt->get_result()->fetch_assoc();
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
    )";
    $params = array_merge($params, [$q,$q,$q,$q,$q,$q,$q]);
    $types .= "sssssss";
}
if ($type !== "") { $where[] = "n.type = ?"; $params[] = $type; $types .= "s"; }
if ($session !== "") { $where[] = "n.session = ?"; $params[] = $session; $types .= "s"; }
if ($id_filiere !== null) { $where[] = "i.id_filiere = ?"; $params[] = $id_filiere; $types .= "i"; }
if ($id_annee !== null) { $where[] = "i.id_annee = ?"; $params[] = $id_annee; $types .= "i"; }
if ($id_module !== null) { $where[] = "n.id_module = ?"; $params[] = $id_module; $types .= "i"; }
if ($id_inscription !== null) { $where[] = "n.id_inscription = ?"; $params[] = $id_inscription; $types .= "i"; }
if ($min_val !== null) { $where[] = "n.valeur >= ?"; $params[] = $min_val; $types .= "d"; }
if ($max_val !== null) { $where[] = "n.valeur <= ?"; $params[] = $max_val; $types .= "d"; }

$whereSql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

// Total
$sqlCount = "
    SELECT COUNT(*) AS total
    FROM note n
    JOIN inscription i ON i.id_inscription = n.id_inscription
    JOIN etudiant e ON e.id_etudiant = i.id_etudiant
    JOIN module m ON m.id_module = n.id_module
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
        n.id_note, n.valeur, n.type, n.session,
        e.matricule, e.nom, e.prenom,
        f.code AS fil_code, a.libelle AS annee,
        m.code AS module_code
    FROM note n
    JOIN inscription i ON i.id_inscription = n.id_inscription
    JOIN etudiant e ON e.id_etudiant = i.id_etudiant
    JOIN filiere f ON f.id_filiere = i.id_filiere
    JOIN annee_academique a ON a.id_annee = i.id_annee
    JOIN module m ON m.id_module = n.id_module
    $whereSql
    ORDER BY n.id_note DESC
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
<title>Gestion des notes</title>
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
    .b-ok{background:#e8fff2;color:#0f7a3a}
    .b-mid{background:#fff3e6;color:#9a4d00}
    .b-bad{background:#ffecec;color:#b42318}
    .muted{color:#6b7280;font-size:13px}
</style>
</head>
<body>

<div class="nav">
    <a href="index.php">🏠 Accueil</a>
    <a href="etudiants.php">🎓 Étudiants</a>
    <a href="notes.php">🧾 Notes</a>
    <a class="btn btn-gray" href="notes.php?<?= h(buildQuery(['action'=>'export'])) ?>">⬇ Export CSV</a>
</div>

<div class="wrap">
    <h1>Gestion des notes</h1>

    <?php if ($msg): ?><div class="msg ok"><?= h($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="msg bad"><?= h($err) ?></div><?php endif; ?>

    <?php if ($action === 'view' && $note): ?>
        <div class="card">
            <div class="topbar">
                <h2>📌 Détails note</h2>
                <div>
                    <a class="btn btn-dark" href="notes.php?<?= h(buildQuery(['action'=>'edit','id'=>$note['id_note']])) ?>">✏ Modifier</a>
                    <a class="btn btn-gray" href="notes.php">⬅ Retour</a>
                </div>
            </div>

            <p><b>ID Note:</b> <?= (int)$note['id_note'] ?> | <b>Valeur:</b> <?= h($note['valeur']) ?> / 20</p>
            <p><b>Type:</b> <?= h($note['type']) ?> | <b>Session:</b> <?= h($note['session']) ?></p>

            <h2>👤 Étudiant / Inscription</h2>
            <p>
                <b>Matricule:</b> <?= h($note['matricule']) ?> |
                <b>Nom:</b> <?= h($note['etu_nom']) ?> <?= h($note['etu_prenom']) ?>
            </p>
            <p>
                <b>Filière:</b> <?= h($note['filiere']) ?> (<?= h($note['fil_code']) ?>) |
                <b>Année:</b> <?= h($note['annee']) ?>
            </p>
            <p class="muted">
                Inscription #<?= (int)$note['id_inscription'] ?> — Statut: <?= h($note['statut_inscription']) ?> — Date: <?= h($note['date_inscription']) ?>
            </p>

            <h2>📚 Module</h2>
            <p><b>Module:</b> <?= h($note['module_intitule']) ?> (<?= h($note['module_code']) ?>)</p>
        </div>

    <?php elseif ($action === 'edit' && $editNote): ?>
        <div class="card">
            <div class="topbar">
                <h2>✏ Modifier note</h2>
                <a class="btn btn-gray" href="notes.php">⬅ Retour</a>
            </div>

            <p class="muted">Tu peux modifier la valeur, le type, la session, le module ou l’inscription.</p>

            <form method="post" action="notes.php?action=edit&id=<?= (int)$editNote['id_note'] ?>">
                <input type="hidden" name="id" value="<?= (int)$editNote['id_note'] ?>">

                <div class="row">
                    <div>
                        <label>Valeur (0..20) *</label>
                        <input name="valeur" type="number" step="0.01" min="0" max="20" value="<?= h($editNote['valeur']) ?>" required>
                    </div>
                    <div>
                        <label>Type *</label>
                        <input name="type" value="<?= h($editNote['type']) ?>" placeholder="Examen, Controle..." required>
                    </div>
                </div>

                <div class="row">
                    <div>
                        <label>Session *</label>
                        <input name="session" value="<?= h($editNote['session']) ?>" placeholder="Normale, Rattrapage..." required>
                    </div>
                    <div>
                        <label>Module *</label>
                        <select name="id_module" required>
                            <?php
                            // Requête fresh (car $modules a déjà été itéré éventuellement dans le rendu)
                            $mods2 = $conn->query("SELECT id_module, code, intitule FROM module ORDER BY intitule");
                            while($m = $mods2->fetch_assoc()):
                            ?>
                                <option value="<?= (int)$m['id_module'] ?>" <?= ((int)$editNote['id_module']===(int)$m['id_module'])?'selected':'' ?>>
                                    <?= h($m['intitule']) ?> (<?= h($m['code']) ?>)
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                </div>

                <label>Inscription *</label>
                <select name="id_inscription" required>
                    <?php
                    $insc2 = $conn->query($inscSql);
                    while($i = $insc2->fetch_assoc()):
                        $label = "#".$i['id_inscription']." — ".$i['matricule']." — ".$i['nom']." ".$i['prenom']." — ".$i['fil_intitule']." (".$i['annee_libelle'].")";
                    ?>
                        <option value="<?= (int)$i['id_inscription'] ?>" <?= ((int)$editNote['id_inscription']===(int)$i['id_inscription'])?'selected':'' ?>>
                            <?= h($label) ?>
                        </option>
                    <?php endwhile; ?>
                </select>

                <button type="submit" name="submit_edit">Enregistrer</button>
            </form>
        </div>

    <?php else: ?>
        <div class="grid">
            <div class="card">
                <h2>➕ Ajouter une note</h2>
                <form method="post" action="notes.php?action=add">
                    <div class="row">
                        <div>
                            <label>Valeur (0..20) *</label>
                            <input name="valeur" type="number" step="0.01" min="0" max="20" required>
                        </div>
                        <div>
                            <label>Type *</label>
                            <input name="type" placeholder="Examen, Controle..." required>
                        </div>
                    </div>

                    <div class="row">
                        <div>
                            <label>Session *</label>
                            <input name="session" placeholder="Normale, Rattrapage..." required>
                        </div>
                        <div>
                            <label>Module *</label>
                            <select name="id_module" required>
                                <option value="">-- Choisir --</option>
                                <?php
                                // On relance pour éviter curseur consommé
                                $mods1 = $conn->query("SELECT id_module, code, intitule FROM module ORDER BY intitule");
                                while($m = $mods1->fetch_assoc()):
                                ?>
                                    <option value="<?= (int)$m['id_module'] ?>">
                                        <?= h($m['intitule']) ?> (<?= h($m['code']) ?>)
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                    </div>

                    <label>Inscription (étudiant + filière + année) *</label>
                    <select name="id_inscription" required>
                        <option value="">-- Choisir --</option>
                        <?php
                        $insc1 = $conn->query($inscSql);
                        while($i = $insc1->fetch_assoc()):
                            $label = "#".$i['id_inscription']." — ".$i['matricule']." — ".$i['nom']." ".$i['prenom']." — ".$i['fil_intitule']." (".$i['annee_libelle'].")";
                        ?>
                            <option value="<?= (int)$i['id_inscription'] ?>"><?= h($label) ?></option>
                        <?php endwhile; ?>
                    </select>

                    <button type="submit" name="submit_add">Ajouter</button>
                    <p class="muted">Doublon exact évité: même inscription + module + type + session.</p>
                </form>
            </div>

            <div class="card">
                <h2>🔍 Recherche & filtres</h2>
                <form method="get" action="notes.php">
                    <label>Recherche (étudiant: matricule/CNE/CNI/nom/prénom, module: code/intitulé)</label>
                    <input name="q" value="<?= h($q) ?>" placeholder="Ex: ETU-2022..., Alaoui, ALGO1...">

                    <div class="row">
                        <div>
                            <label>Type</label>
                            <input name="type" value="<?= h($type) ?>" placeholder="Examen, Controle...">
                        </div>
                        <div>
                            <label>Session</label>
                            <input name="session" value="<?= h($session) ?>" placeholder="Normale, Rattrapage...">
                        </div>
                    </div>

                    <div class="row">
                        <div>
                            <label>Filière</label>
                            <select name="id_filiere">
                                <option value="">Toutes</option>
                                <?php
                                $fil2 = $conn->query("SELECT id_filiere, code, intitule FROM filiere ORDER BY intitule");
                                while($f = $fil2->fetch_assoc()):
                                ?>
                                    <option value="<?= (int)$f['id_filiere'] ?>" <?= ($id_filiere===(int)$f['id_filiere'])?'selected':'' ?>>
                                        <?= h($f['intitule']) ?> (<?= h($f['code']) ?>)
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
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
                    </div>

                    <div class="row">
                        <div>
                            <label>Module</label>
                            <select name="id_module">
                                <option value="">Tous</option>
                                <?php
                                $modsF = $conn->query("SELECT id_module, code, intitule FROM module ORDER BY intitule");
                                while($m = $modsF->fetch_assoc()):
                                ?>
                                    <option value="<?= (int)$m['id_module'] ?>" <?= ($id_module===(int)$m['id_module'])?'selected':'' ?>>
                                        <?= h($m['intitule']) ?> (<?= h($m['code']) ?>)
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div>
                            <label>Inscription</label>
                            <select name="id_inscription">
                                <option value="">Toutes</option>
                                <?php
                                $inscF = $conn->query($inscSql);
                                while($i = $inscF->fetch_assoc()):
                                    $label = "#".$i['id_inscription']." — ".$i['matricule']." — ".$i['nom']." ".$i['prenom']." — ".$i['fil_intitule']." (".$i['annee_libelle'].")";
                                ?>
                                    <option value="<?= (int)$i['id_inscription'] ?>" <?= ($id_inscription===(int)$i['id_inscription'])?'selected':'' ?>>
                                        <?= h($label) ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                    </div>

                    <div class="row">
                        <div>
                            <label>Valeur min</label>
                            <input name="min_val" type="number" step="0.01" min="0" max="20" value="<?= h($min_val ?? "") ?>" placeholder="0">
                        </div>
                        <div>
                            <label>Valeur max</label>
                            <input name="max_val" type="number" step="0.01" min="0" max="20" value="<?= h($max_val ?? "") ?>" placeholder="20">
                        </div>
                    </div>

                    <button type="submit">Appliquer</button>
                    <p class="muted">Filtres filière/année passent par INSCRIPTION (JOIN).</p>
                </form>
            </div>
        </div>

        <div class="card" style="margin-top:16px;">
            <div class="topbar">
                <h2>📋 Liste des notes</h2>
                <div class="muted">Total: <b><?= (int)$total ?></b></div>
            </div>

            <table>
                <tr>
                    <th>ID</th>
                    <th>Étudiant</th>
                    <th>Module</th>
                    <th>Type</th>
                    <th>Session</th>
                    <th>Valeur</th>
                    <th>Filière</th>
                    <th>Année</th>
                    <th>Actions</th>
                </tr>

                <?php while($n = $list->fetch_assoc()): ?>
                    <?php
                        $badgeClass = "b-mid";
                        if ((float)$n['valeur'] >= 12) $badgeClass = "b-ok";
                        if ((float)$n['valeur'] < 10) $badgeClass = "b-bad";
                    ?>
                    <tr>
                        <td><?= (int)$n['id_note'] ?></td>
                        <td><?= h($n['matricule']) ?><br><span class="muted"><?= h($n['nom']." ".$n['prenom']) ?></span></td>
                        <td><?= h($n['module_code']) ?></td>
                        <td><?= h($n['type']) ?></td>
                        <td><?= h($n['session']) ?></td>
                        <td><span class="badge <?= h($badgeClass) ?>"><?= h($n['valeur']) ?></span></td>
                        <td><?= h($n['fil_code']) ?></td>
                        <td><?= h($n['annee']) ?></td>
                        <td>
                            <a class="btn btn-dark" href="notes.php?<?= h(buildQuery(['action'=>'view','id'=>$n['id_note']])) ?>">👁</a>
                            <a class="btn btn-gray" href="notes.php?<?= h(buildQuery(['action'=>'edit','id'=>$n['id_note']])) ?>">✏</a>
                            <a class="btn btn-red"
                               href="notes.php?<?= h(buildQuery(['action'=>'delete','id'=>$n['id_note']])) ?>"
                               onclick="return confirm('Supprimer cette note ?');">🗑</a>
                        </td>
                    </tr>
                <?php endwhile; ?>
            </table>

            <div class="pagination">
                <span class="muted">Page <?= (int)$page ?> / <?= (int)$totalPages ?></span>
                <?php if ($page > 1): ?>
                    <a class="btn btn-gray" href="notes.php?<?= h(buildQuery(['page'=>$page-1])) ?>">◀</a>
                <?php endif; ?>
                <?php if ($page < $totalPages): ?>
                    <a class="btn btn-gray" href="notes.php?<?= h(buildQuery(['page'=>$page+1])) ?>">▶</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

</body>
</html>
