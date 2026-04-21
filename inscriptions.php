<?php
// inscriptions.php — CRUD + recherche + filtres + détails + export + pagination
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once "db.php";

// ------------------------------
// Helpers
// ------------------------------
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function redirect($url = "inscriptions.php") { header("Location: $url"); exit; }

$msg = "";
$err = "";

// ------------------------------
// Params
// ------------------------------
$action = $_GET['action'] ?? 'list';
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Filtres / recherche
$q = trim($_GET['q'] ?? ""); // recherche sur matricule/cne/cni/nom/prenom
$statut_insc = trim($_GET['statut_inscription'] ?? "");
$id_filiere = isset($_GET['id_filiere']) && $_GET['id_filiere'] !== "" ? (int)$_GET['id_filiere'] : null;
$id_annee = isset($_GET['id_annee']) && $_GET['id_annee'] !== "" ? (int)$_GET['id_annee'] : null;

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

    if ($q !== "") {
        $where[] = "(e.matricule LIKE CONCAT('%', ?, '%')
                OR e.cne LIKE CONCAT('%', ?, '%')
                OR e.cni LIKE CONCAT('%', ?, '%')
                OR e.nom LIKE CONCAT('%', ?, '%')
                OR e.prenom LIKE CONCAT('%', ?, '%'))";
        $params = array_merge($params, [$q,$q,$q,$q,$q]);
        $types .= "sssss";
    }
    if ($statut_insc !== "") { $where[] = "i.statut_inscription = ?"; $params[] = $statut_insc; $types .= "s"; }
    if ($id_filiere !== null) { $where[] = "i.id_filiere = ?"; $params[] = $id_filiere; $types .= "i"; }
    if ($id_annee !== null) { $where[] = "i.id_annee = ?"; $params[] = $id_annee; $types .= "i"; }

    $whereSql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

    $sql = "
        SELECT
          i.id_inscription, i.date_inscription, i.statut_inscription,
          e.matricule, e.cne, e.cni, e.nom, e.prenom,
          f.code AS fil_code, f.intitule AS fil_intitule,
          a.libelle AS annee_libelle
        FROM inscription i
        JOIN etudiant e ON e.id_etudiant = i.id_etudiant
        JOIN filiere f ON f.id_filiere = i.id_filiere
        JOIN annee_academique a ON a.id_annee = i.id_annee
        $whereSql
        ORDER BY i.id_inscription DESC
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) { http_response_code(500); exit("Erreur SQL export"); }
    if ($types !== "") $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="inscriptions.csv"');

    $out = fopen('php://output', 'w');
    fputcsv($out, [
        "id_inscription","date_inscription","statut_inscription",
        "matricule","cne","cni","nom","prenom",
        "filiere_code","filiere_intitule","annee"
    ]);

    while ($row = $res->fetch_assoc()) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

// ------------------------------
// AJOUT inscription (POST)
// ------------------------------
if ($action === 'add' && isset($_POST['submit_add'])) {
    $date_inscription = trim($_POST['date_inscription'] ?? "");
    $statut_new = trim($_POST['statut_inscription'] ?? "");
    $id_etudiant_new = (int)($_POST['id_etudiant'] ?? 0);
    $id_filiere_new  = (int)($_POST['id_filiere'] ?? 0);
    $id_annee_new    = (int)($_POST['id_annee'] ?? 0);

    $allowedStatuts = ["Active","Suspendue","Cloturee"];

    if ($date_inscription === "" || $id_etudiant_new<=0 || $id_filiere_new<=0 || $id_annee_new<=0) {
        $err = "❌ Champs obligatoires manquants.";
    } elseif (!in_array($statut_new, $allowedStatuts, true)) {
        $err = "❌ Statut d'inscription invalide.";
    } else {
        // Empêcher doublon: même étudiant + même filière + même année
        $check = $conn->prepare("
            SELECT id_inscription
            FROM inscription
            WHERE id_etudiant=? AND id_filiere=? AND id_annee=?
            LIMIT 1
        ");
        $check->bind_param("iii", $id_etudiant_new, $id_filiere_new, $id_annee_new);
        $check->execute();
        $dup = $check->get_result()->fetch_assoc();

        if ($dup) {
            $err = "❌ Doublon: cet étudiant est déjà inscrit dans cette filière pour cette année.";
        } else {
            $stmt = $conn->prepare("
                INSERT INTO inscription (date_inscription, statut_inscription, id_etudiant, id_filiere, id_annee)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("ssiii", $date_inscription, $statut_new, $id_etudiant_new, $id_filiere_new, $id_annee_new);
            if ($stmt->execute()) {
                redirect("inscriptions.php?msg=add_ok");
            } else {
                $err = "❌ Erreur d'ajout : " . h($conn->error);
            }
        }
    }
}

// ------------------------------
// MODIFIER inscription (POST)
// Autorisé: date_inscription, statut_inscription, filière, année
// (etudiant aussi si tu veux; ici autorisé)
// ------------------------------
if ($action === 'edit' && isset($_POST['submit_edit'])) {
    $id_post = (int)($_POST['id'] ?? 0);
    $date_inscription = trim($_POST['date_inscription'] ?? "");
    $statut_new = trim($_POST['statut_inscription'] ?? "");
    $id_etudiant_new = (int)($_POST['id_etudiant'] ?? 0);
    $id_filiere_new  = (int)($_POST['id_filiere'] ?? 0);
    $id_annee_new    = (int)($_POST['id_annee'] ?? 0);

    $allowedStatuts = ["Active","Suspendue","Cloturee"];

    if ($id_post<=0 || $date_inscription==="" || $id_etudiant_new<=0 || $id_filiere_new<=0 || $id_annee_new<=0) {
        $err = "❌ Champs obligatoires manquants.";
    } elseif (!in_array($statut_new, $allowedStatuts, true)) {
        $err = "❌ Statut d'inscription invalide.";
    } else {
        // Vérifier doublon (en excluant l'id actuel)
        $check = $conn->prepare("
            SELECT id_inscription
            FROM inscription
            WHERE id_etudiant=? AND id_filiere=? AND id_annee=? AND id_inscription<>?
            LIMIT 1
        ");
        $check->bind_param("iiii", $id_etudiant_new, $id_filiere_new, $id_annee_new, $id_post);
        $check->execute();
        $dup = $check->get_result()->fetch_assoc();

        if ($dup) {
            $err = "❌ Doublon: cet étudiant a déjà une inscription identique (filière + année).";
        } else {
            $stmt = $conn->prepare("
                UPDATE inscription
                SET date_inscription=?, statut_inscription=?, id_etudiant=?, id_filiere=?, id_annee=?
                WHERE id_inscription=?
            ");
            $stmt->bind_param("ssiiii", $date_inscription, $statut_new, $id_etudiant_new, $id_filiere_new, $id_annee_new, $id_post);
            if ($stmt->execute()) {
                redirect("inscriptions.php?msg=edit_ok");
            } else {
                $err = "❌ Erreur de modification : " . h($conn->error);
            }
        }
    }
}

// ------------------------------
// SUPPRIMER inscription (GET)
// Notes/absences/résultats sont supprimés via ON DELETE CASCADE
// ------------------------------
if ($action === 'delete' && $id > 0) {
    $stmt = $conn->prepare("DELETE FROM inscription WHERE id_inscription=?");
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) {
        redirect("inscriptions.php?msg=del_ok");
    } else {
        $err = "❌ Erreur de suppression : " . h($conn->error);
    }
}

// ------------------------------
// Messages rapides
// ------------------------------
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'add_ok') $msg = "✅ Inscription ajoutée avec succès.";
    if ($_GET['msg'] === 'edit_ok') $msg = "✅ Inscription modifiée avec succès.";
    if ($_GET['msg'] === 'del_ok') $msg = "✅ Inscription supprimée (notes/absences/résultats supprimés via cascade).";
}

// ------------------------------
// Données pour selects
// ------------------------------
$etudiants = $conn->query("SELECT id_etudiant, matricule, nom, prenom FROM etudiant ORDER BY nom, prenom");
$filieres  = $conn->query("SELECT id_filiere, code, intitule FROM filiere ORDER BY intitule");
$annees    = $conn->query("SELECT id_annee, libelle, statut FROM annee_academique ORDER BY date_debut DESC");

// ------------------------------
// VIEW: détails inscription (+ notes + absences + résultats)
// ------------------------------
$insc = null;
$notes = null;
$absences = null;
$resultats = null;

if ($action === 'view' && $id > 0) {
    $stmt = $conn->prepare("
        SELECT
          i.*,
          e.matricule, e.cne, e.cni, e.nom, e.prenom,
          f.code AS fil_code, f.intitule AS fil_intitule,
          a.libelle AS annee_libelle
        FROM inscription i
        JOIN etudiant e ON e.id_etudiant=i.id_etudiant
        JOIN filiere f ON f.id_filiere=i.id_filiere
        JOIN annee_academique a ON a.id_annee=i.id_annee
        WHERE i.id_inscription=?
    ");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $insc = $stmt->get_result()->fetch_assoc();

    // Notes
    $stmtN = $conn->prepare("
        SELECT n.id_note, n.valeur, n.type, n.session, m.code AS mod_code, m.intitule AS mod_intitule
        FROM note n
        JOIN module m ON m.id_module = n.id_module
        WHERE n.id_inscription=?
        ORDER BY m.code, n.type
    ");
    $stmtN->bind_param("i", $id);
    $stmtN->execute();
    $notes = $stmtN->get_result();

    // Absences
    $stmtA = $conn->prepare("
        SELECT ab.id_absence, ab.date_absence, ab.justifiee, ab.motif, m.code AS mod_code, m.intitule AS mod_intitule
        FROM absence ab
        JOIN module m ON m.id_module = ab.id_module
        WHERE ab.id_inscription=?
        ORDER BY ab.date_absence DESC
    ");
    $stmtA->bind_param("i", $id);
    $stmtA->execute();
    $absences = $stmtA->get_result();

    // Résultats par semestre
    $stmtR = $conn->prepare("
        SELECT r.id_resultat, r.decision, r.mention, s.code AS sem_code, s.ordre, a.libelle AS annee_libelle
        FROM resultat r
        JOIN semestre s ON s.id_semestre = r.id_semestre
        JOIN annee_academique a ON a.id_annee = s.id_annee
        WHERE r.id_inscription=?
        ORDER BY a.date_debut DESC, s.ordre ASC
    ");
    $stmtR->bind_param("i", $id);
    $stmtR->execute();
    $resultats = $stmtR->get_result();
}

// ------------------------------
// VIEW: load inscription for edit
// ------------------------------
$editInsc = null;
if ($action === 'edit' && $id > 0 && !isset($_POST['submit_edit'])) {
    $stmt = $conn->prepare("SELECT * FROM inscription WHERE id_inscription=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $editInsc = $stmt->get_result()->fetch_assoc();
}

// ------------------------------
// LIST: récupérer liste + total (avec filtres)
// ------------------------------
$where = [];
$params = [];
$types = "";

if ($q !== "") {
    $where[] = "(e.matricule LIKE CONCAT('%', ?, '%')
            OR e.cne LIKE CONCAT('%', ?, '%')
            OR e.cni LIKE CONCAT('%', ?, '%')
            OR e.nom LIKE CONCAT('%', ?, '%')
            OR e.prenom LIKE CONCAT('%', ?, '%'))";
    $params = array_merge($params, [$q,$q,$q,$q,$q]);
    $types .= "sssss";
}
if ($statut_insc !== "") { $where[] = "i.statut_inscription = ?"; $params[] = $statut_insc; $types .= "s"; }
if ($id_filiere !== null) { $where[] = "i.id_filiere = ?"; $params[] = $id_filiere; $types .= "i"; }
if ($id_annee !== null) { $where[] = "i.id_annee = ?"; $params[] = $id_annee; $types .= "i"; }

$whereSql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

// Total
$sqlCount = "
    SELECT COUNT(*) AS total
    FROM inscription i
    JOIN etudiant e ON e.id_etudiant = i.id_etudiant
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
      i.id_inscription, i.date_inscription, i.statut_inscription,
      e.id_etudiant, e.matricule, e.nom, e.prenom,
      f.intitule AS filiere, f.code AS fil_code,
      a.libelle AS annee
    FROM inscription i
    JOIN etudiant e ON e.id_etudiant = i.id_etudiant
    JOIN filiere f ON f.id_filiere = i.id_filiere
    JOIN annee_academique a ON a.id_annee = i.id_annee
    $whereSql
    ORDER BY i.id_inscription DESC
    LIMIT ? OFFSET ?
";
$stmtL = $conn->prepare($sqlList);
if (!$stmtL) { $err = "❌ Erreur SQL : " . h($conn->error); }

$typesList = $types . "ii";
$paramsList = array_merge($params, [$perPage, $offset]);
$stmtL->bind_param($typesList, ...$paramsList);
$stmtL->execute();
$list = $stmtL->get_result();

// Garder filtres dans les liens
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
<title>Gestion des inscriptions</title>
<style>
    body{margin:0;font-family:Arial;background:#f4f6f9;color:#111}
    .nav{background:#1e293b;padding:14px 24px;display:flex;gap:14px;align-items:center;flex-wrap:wrap}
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
    .b-actif{background:#e8fff2;color:#0f7a3a}
    .b-susp{background:#fff3e6;color:#9a4d00}
    .b-clot{background:#eef2ff;color:#3730a3}
    .muted{color:#6b7280;font-size:13px}
</style>
</head>
<body>

<div class="nav">
    <a href="index.php">🏠 Accueil</a>
    <a href="etudiants.php">🎓 Étudiants</a>
    <a href="inscriptions.php">📝 Inscriptions</a>
    <a class="btn btn-gray" href="inscriptions.php?<?= h(buildQuery(['action'=>'export'])) ?>">⬇ Export CSV</a>
</div>

<div class="wrap">
    <h1>Gestion des inscriptions</h1>

    <?php if ($msg): ?><div class="msg ok"><?= h($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="msg bad"><?= h($err) ?></div><?php endif; ?>

    <?php if ($action === 'view' && $insc): ?>
        <div class="card">
            <div class="topbar">
                <h2>📌 Détails inscription</h2>
                <div>
                    <a class="btn btn-dark" href="inscriptions.php?<?= h(buildQuery(['action'=>'edit','id'=>$insc['id_inscription']])) ?>">✏ Modifier</a>
                    <a class="btn btn-gray" href="inscriptions.php">⬅ Retour</a>
                </div>
            </div>

            <p>
                <b>ID:</b> <?= (int)$insc['id_inscription'] ?> |
                <b>Date:</b> <?= h($insc['date_inscription']) ?> |
                <b>Statut:</b>
                <?php if ($insc['statut_inscription']==='Active'): ?>
                    <span class="badge b-actif">Active</span>
                <?php elseif ($insc['statut_inscription']==='Suspendue'): ?>
                    <span class="badge b-susp">Suspendue</span>
                <?php else: ?>
                    <span class="badge b-clot">Cloturee</span>
                <?php endif; ?>
            </p>

            <p>
                <b>Étudiant:</b> <?= h($insc['nom']) ?> <?= h($insc['prenom']) ?>
                (<?= h($insc['matricule']) ?>) |
                <b>Filière:</b> <?= h($insc['fil_intitule']) ?> (<?= h($insc['fil_code']) ?>) |
                <b>Année:</b> <?= h($insc['annee_libelle']) ?>
            </p>

            <h2>📚 Notes associées</h2>
            <?php if ($notes && $notes->num_rows > 0): ?>
                <table>
                    <tr><th>ID</th><th>Module</th><th>Type</th><th>Session</th><th>Valeur</th></tr>
                    <?php while($n = $notes->fetch_assoc()): ?>
                        <tr>
                            <td><?= (int)$n['id_note'] ?></td>
                            <td><?= h($n['mod_intitule']) ?> (<?= h($n['mod_code']) ?>)</td>
                            <td><?= h($n['type']) ?></td>
                            <td><?= h($n['session']) ?></td>
                            <td><b><?= h($n['valeur']) ?></b></td>
                        </tr>
                    <?php endwhile; ?>
                </table>
            <?php else: ?>
                <p class="muted">Aucune note pour cette inscription.</p>
            <?php endif; ?>

            <h2>🚫 Absences associées</h2>
            <?php if ($absences && $absences->num_rows > 0): ?>
                <table>
                    <tr><th>ID</th><th>Date</th><th>Module</th><th>Justifiée</th><th>Motif</th></tr>
                    <?php while($ab = $absences->fetch_assoc()): ?>
                        <tr>
                            <td><?= (int)$ab['id_absence'] ?></td>
                            <td><?= h($ab['date_absence']) ?></td>
                            <td><?= h($ab['mod_intitule']) ?> (<?= h($ab['mod_code']) ?>)</td>
                            <td><?= $ab['justifiee'] ? 'Oui' : 'Non' ?></td>
                            <td><?= h($ab['motif'] ?? '-') ?></td>
                        </tr>
                    <?php endwhile; ?>
                </table>
            <?php else: ?>
                <p class="muted">Aucune absence pour cette inscription.</p>
            <?php endif; ?>

            <h2>🏁 Résultats (semestres)</h2>
            <?php if ($resultats && $resultats->num_rows > 0): ?>
                <table>
                    <tr><th>ID</th><th>Année</th><th>Semestre</th><th>Décision</th><th>Mention</th></tr>
                    <?php while($r = $resultats->fetch_assoc()): ?>
                        <tr>
                            <td><?= (int)$r['id_resultat'] ?></td>
                            <td><?= h($r['annee_libelle']) ?></td>
                            <td><?= h($r['sem_code']) ?> (ordre <?= (int)$r['ordre'] ?>)</td>
                            <td><?= h($r['decision']) ?></td>
                            <td><?= h($r['mention'] ?? '-') ?></td>
                        </tr>
                    <?php endwhile; ?>
                </table>
            <?php else: ?>
                <p class="muted">Aucun résultat enregistré pour cette inscription.</p>
            <?php endif; ?>

            <p class="muted">⚠ La suppression d’une inscription supprimera notes/absences/résultats (ON DELETE CASCADE).</p>
        </div>

    <?php elseif ($action === 'edit' && $editInsc): ?>
        <div class="card">
            <div class="topbar">
                <h2>✏ Modifier inscription</h2>
                <a class="btn btn-gray" href="inscriptions.php">⬅ Retour</a>
            </div>

            <form method="post" action="inscriptions.php?action=edit&id=<?= (int)$editInsc['id_inscription'] ?>">
                <input type="hidden" name="id" value="<?= (int)$editInsc['id_inscription'] ?>">

                <div class="row">
                    <div>
                        <label>Date inscription *</label>
                        <input type="date" name="date_inscription" value="<?= h($editInsc['date_inscription']) ?>" required>
                    </div>
                    <div>
                        <label>Statut *</label>
                        <select name="statut_inscription" required>
                            <?php
                                $st = $editInsc['statut_inscription'];
                                foreach (["Active","Suspendue","Cloturee"] as $opt) {
                                    $sel = ($st===$opt) ? "selected" : "";
                                    echo "<option $sel>$opt</option>";
                                }
                            ?>
                        </select>
                    </div>
                </div>

                <label>Étudiant *</label>
                <select name="id_etudiant" required>
                    <?php
                    $et2 = $conn->query("SELECT id_etudiant, matricule, nom, prenom FROM etudiant ORDER BY nom, prenom");
                    while($e = $et2->fetch_assoc()):
                        $sel = ((int)$editInsc['id_etudiant'] === (int)$e['id_etudiant']) ? "selected" : "";
                    ?>
                        <option value="<?= (int)$e['id_etudiant'] ?>" <?= $sel ?>>
                            <?= h($e['nom']) ?> <?= h($e['prenom']) ?> — <?= h($e['matricule']) ?>
                        </option>
                    <?php endwhile; ?>
                </select>

                <div class="row">
                    <div>
                        <label>Filière *</label>
                        <select name="id_filiere" required>
                            <?php
                            $fi2 = $conn->query("SELECT id_filiere, code, intitule FROM filiere ORDER BY intitule");
                            while($f = $fi2->fetch_assoc()):
                                $sel = ((int)$editInsc['id_filiere'] === (int)$f['id_filiere']) ? "selected" : "";
                            ?>
                                <option value="<?= (int)$f['id_filiere'] ?>" <?= $sel ?>>
                                    <?= h($f['intitule']) ?> (<?= h($f['code']) ?>)
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div>
                        <label>Année académique *</label>
                        <select name="id_annee" required>
                            <?php
                            $an2 = $conn->query("SELECT id_annee, libelle, statut FROM annee_academique ORDER BY date_debut DESC");
                            while($a = $an2->fetch_assoc()):
                                $sel = ((int)$editInsc['id_annee'] === (int)$a['id_annee']) ? "selected" : "";
                            ?>
                                <option value="<?= (int)$a['id_annee'] ?>" <?= $sel ?>>
                                    <?= h($a['libelle']) ?> (<?= h($a['statut']) ?>)
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                </div>

                <button type="submit" name="submit_edit">Enregistrer</button>
                <p class="muted">Doublon interdit: même étudiant + même filière + même année.</p>
            </form>
        </div>

    <?php else: ?>
        <div class="grid">
            <div class="card">
                <h2>➕ Ajouter une inscription</h2>
                <form method="post" action="inscriptions.php?action=add">
                    <div class="row">
                        <div>
                            <label>Date inscription *</label>
                            <input type="date" name="date_inscription" required value="<?= h(date('Y-m-d')) ?>">
                        </div>
                        <div>
                            <label>Statut *</label>
                            <select name="statut_inscription" required>
                                <option>Active</option>
                                <option>Suspendue</option>
                                <option>Cloturee</option>
                            </select>
                        </div>
                    </div>

                    <label>Étudiant *</label>
                    <select name="id_etudiant" required>
                        <option value="">-- choisir --</option>
                        <?php while($e = $etudiants->fetch_assoc()): ?>
                            <option value="<?= (int)$e['id_etudiant'] ?>">
                                <?= h($e['nom']) ?> <?= h($e['prenom']) ?> — <?= h($e['matricule']) ?>
                            </option>
                        <?php endwhile; ?>
                    </select>

                    <div class="row">
                        <div>
                            <label>Filière *</label>
                            <select name="id_filiere" required>
                                <option value="">-- choisir --</option>
                                <?php while($f = $filieres->fetch_assoc()): ?>
                                    <option value="<?= (int)$f['id_filiere'] ?>">
                                        <?= h($f['intitule']) ?> (<?= h($f['code']) ?>)
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div>
                            <label>Année académique *</label>
                            <select name="id_annee" required>
                                <option value="">-- choisir --</option>
                                <?php while($a = $annees->fetch_assoc()): ?>
                                    <option value="<?= (int)$a['id_annee'] ?>">
                                        <?= h($a['libelle']) ?> (<?= h($a['statut']) ?>)
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                    </div>

                    <button type="submit" name="submit_add">Ajouter</button>
                    <p class="muted">Doublon interdit: même étudiant + même filière + même année.</p>
                </form>
            </div>

            <div class="card">
                <h2>🔍 Recherche & filtres</h2>
                <form method="get" action="inscriptions.php">
                    <label>Recherche étudiant (matricule, CNE, CNI, nom, prénom)</label>
                    <input name="q" value="<?= h($q) ?>" placeholder="Ex: ETU-2022..., R111..., Alaoui...">

                    <div class="row">
                        <div>
                            <label>Statut inscription</label>
                            <select name="statut_inscription">
                                <option value="">Tous</option>
                                <option <?= $statut_insc==='Active'?'selected':'' ?>>Active</option>
                                <option <?= $statut_insc==='Suspendue'?'selected':'' ?>>Suspendue</option>
                                <option <?= $statut_insc==='Cloturee'?'selected':'' ?>>Cloturee</option>
                            </select>
                        </div>
                        <div>
                            <label>Filière</label>
                            <select name="id_filiere">
                                <option value="">Toutes</option>
                                <?php
                                $f0 = $conn->query("SELECT id_filiere, code, intitule FROM filiere ORDER BY intitule");
                                while($f = $f0->fetch_assoc()):
                                ?>
                                    <option value="<?= (int)$f['id_filiere'] ?>" <?= ($id_filiere===(int)$f['id_filiere'])?'selected':'' ?>>
                                        <?= h($f['intitule']) ?> (<?= h($f['code']) ?>)
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                    </div>

                    <label>Année académique</label>
                    <select name="id_annee">
                        <option value="">Toutes</option>
                        <?php
                        $a0 = $conn->query("SELECT id_annee, libelle FROM annee_academique ORDER BY date_debut DESC");
                        while($a = $a0->fetch_assoc()):
                        ?>
                            <option value="<?= (int)$a['id_annee'] ?>" <?= ($id_annee===(int)$a['id_annee'])?'selected':'' ?>>
                                <?= h($a['libelle']) ?>
                            </option>
                        <?php endwhile; ?>
                    </select>

                    <button type="submit">Appliquer</button>
                    <p class="muted">Recherche sur table ETUDIANT via JOIN.</p>
                </form>
            </div>
        </div>

        <div class="card" style="margin-top:16px;">
            <div class="topbar">
                <h2>📋 Liste des inscriptions</h2>
                <div class="muted">Total: <b><?= (int)$total ?></b></div>
            </div>

            <table>
                <tr>
                    <th>ID</th><th>Date</th><th>Statut</th>
                    <th>Étudiant</th><th>Filière</th><th>Année</th><th>Actions</th>
                </tr>

                <?php while($i = $list->fetch_assoc()): ?>
                    <tr>
                        <td><?= (int)$i['id_inscription'] ?></td>
                        <td><?= h($i['date_inscription']) ?></td>
                        <td>
                            <?php if ($i['statut_inscription']==='Active'): ?>
                                <span class="badge b-actif">Active</span>
                            <?php elseif ($i['statut_inscription']==='Suspendue'): ?>
                                <span class="badge b-susp">Suspendue</span>
                            <?php else: ?>
                                <span class="badge b-clot">Cloturee</span>
                            <?php endif; ?>
                        </td>
                        <td><?= h($i['nom']) ?> <?= h($i['prenom']) ?><br><span class="muted"><?= h($i['matricule']) ?></span></td>
                        <td><?= h($i['filiere']) ?> (<?= h($i['fil_code']) ?>)</td>
                        <td><?= h($i['annee']) ?></td>
                        <td>
                            <a class="btn btn-dark" href="inscriptions.php?<?= h(buildQuery(['action'=>'view','id'=>$i['id_inscription']])) ?>">👁</a>
                            <a class="btn btn-gray" href="inscriptions.php?<?= h(buildQuery(['action'=>'edit','id'=>$i['id_inscription']])) ?>">✏</a>
                            <a class="btn btn-red"
                               href="inscriptions.php?<?= h(buildQuery(['action'=>'delete','id'=>$i['id_inscription']])) ?>"
                               onclick="return confirm('Supprimer cette inscription ? (Notes/absences/résultats supprimés via cascade)');">🗑</a>
                        </td>
                    </tr>
                <?php endwhile; ?>
            </table>

            <div class="pagination">
                <span class="muted">Page <?= (int)$page ?> / <?= (int)$totalPages ?></span>
                <?php if ($page > 1): ?>
                    <a class="btn btn-gray" href="inscriptions.php?<?= h(buildQuery(['page'=>$page-1])) ?>">◀</a>
                <?php endif; ?>
                <?php if ($page < $totalPages): ?>
                    <a class="btn btn-gray" href="inscriptions.php?<?= h(buildQuery(['page'=>$page+1])) ?>">▶</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

</body>
</html>
