<?php
// semestre.php — CRUD + recherche + filtres + détails + export + pagination
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once "db.php";

// ------------------------------
// Helpers
// ------------------------------
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function redirect($url = "semestre.php") {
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
$q = trim($_GET['q'] ?? "");                 // code (S1, S2...)
$id_annee = isset($_GET['id_annee']) && $_GET['id_annee'] !== "" ? (int)$_GET['id_annee'] : null;
$ordre = isset($_GET['ordre']) && $_GET['ordre'] !== "" ? (int)$_GET['ordre'] : null;
$from = trim($_GET['from'] ?? "");           // date_debut >= from
$to   = trim($_GET['to'] ?? "");             // date_fin <= to

// Pagination
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

// ------------------------------
// Helper query string (garder filtres)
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
// LISTE années pour selects
// ------------------------------
$annees = $conn->query("SELECT id_annee, libelle, date_debut, date_fin, statut FROM annee_academique ORDER BY date_debut DESC");

// ------------------------------
// EXPORT CSV
// ------------------------------
if ($action === 'export') {
    $where = [];
    $params = [];
    $types = "";

    if ($q !== "") {
        $where[] = "(s.code LIKE CONCAT('%', ?, '%'))";
        $params[] = $q;
        $types .= "s";
    }
    if ($id_annee !== null) {
        $where[] = "s.id_annee = ?";
        $params[] = $id_annee;
        $types .= "i";
    }
    if ($ordre !== null) {
        $where[] = "s.ordre = ?";
        $params[] = $ordre;
        $types .= "i";
    }
    if ($from !== "") {
        $where[] = "s.date_debut >= ?";
        $params[] = $from;
        $types .= "s";
    }
    if ($to !== "") {
        $where[] = "s.date_fin <= ?";
        $params[] = $to;
        $types .= "s";
    }

    $whereSql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

    $sql = "
        SELECT
          s.id_semestre, s.code, s.ordre, s.date_debut, s.date_fin,
          a.libelle AS annee_libelle
        FROM semestre s
        JOIN annee_academique a ON a.id_annee = s.id_annee
        $whereSql
        ORDER BY a.date_debut DESC, s.ordre ASC, s.id_semestre DESC
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) { http_response_code(500); exit("Erreur SQL"); }
    if ($types !== "") $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="semestres.csv"');

    $out = fopen('php://output', 'w');
    fputcsv($out, ["id_semestre","code","ordre","date_debut","date_fin","annee_academique"]);

    while ($row = $res->fetch_assoc()) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

// ------------------------------
// AJOUT semestre (POST)
// ------------------------------
if ($action === 'add' && isset($_POST['submit_add'])) {
    $code = trim($_POST['code'] ?? "");
    $ordre_new = (int)($_POST['ordre'] ?? 0);
    $date_debut = trim($_POST['date_debut'] ?? "");
    $date_fin = trim($_POST['date_fin'] ?? "");
    $id_annee_new = (int)($_POST['id_annee'] ?? 0);

    if ($code === "" || $ordre_new <= 0 || $date_debut === "" || $date_fin === "" || $id_annee_new <= 0) {
        $err = "❌ Champs obligatoires manquants.";
    } elseif ($date_debut > $date_fin) {
        $err = "❌ Dates invalides : date_debut doit être <= date_fin.";
    } else {
        // Optionnel mais utile : vérifier que les dates sont dans l’intervalle de l’année académique
        $chkY = $conn->prepare("SELECT date_debut, date_fin FROM annee_academique WHERE id_annee=?");
        $chkY->bind_param("i", $id_annee_new);
        $chkY->execute();
        $yearRow = $chkY->get_result()->fetch_assoc();

        if (!$yearRow) {
            $err = "❌ Année académique invalide.";
        } else {
            $yStart = $yearRow['date_debut'];
            $yEnd   = $yearRow['date_fin'];
            if ($date_debut < $yStart || $date_fin > $yEnd) {
                $err = "❌ Les dates du semestre doivent être comprises dans l'année académique ($yStart → $yEnd).";
            } else {
                // Unicité logique: (code, ordre, année)
                $check = $conn->prepare("SELECT id_semestre FROM semestre WHERE code=? AND ordre=? AND id_annee=?");
                $check->bind_param("sii", $code, $ordre_new, $id_annee_new);
                $check->execute();
                $dup = $check->get_result()->fetch_assoc();

                if ($dup) {
                    $err = "❌ Ce semestre existe déjà (même code + ordre + année).";
                } else {
                    $stmt = $conn->prepare("
                        INSERT INTO semestre (code, ordre, date_debut, date_fin, id_annee)
                        VALUES (?, ?, ?, ?, ?)
                    ");
                    $stmt->bind_param("sissi", $code, $ordre_new, $date_debut, $date_fin, $id_annee_new);

                    if ($stmt->execute()) {
                        redirect("semestre.php?msg=add_ok");
                    } else {
                        $err = "❌ Erreur d'ajout : " . h($conn->error);
                    }
                }
            }
        }
    }
}

// ------------------------------
// MODIFIER semestre (POST)
// Autorisé: code, ordre, dates, année
// ------------------------------
if ($action === 'edit' && isset($_POST['submit_edit'])) {
    $id_post = (int)($_POST['id'] ?? 0);
    $code = trim($_POST['code'] ?? "");
    $ordre_new = (int)($_POST['ordre'] ?? 0);
    $date_debut = trim($_POST['date_debut'] ?? "");
    $date_fin = trim($_POST['date_fin'] ?? "");
    $id_annee_new = (int)($_POST['id_annee'] ?? 0);

    if ($id_post <= 0 || $code === "" || $ordre_new <= 0 || $date_debut === "" || $date_fin === "" || $id_annee_new <= 0) {
        $err = "❌ Champs obligatoires manquants.";
    } elseif ($date_debut > $date_fin) {
        $err = "❌ Dates invalides : date_debut doit être <= date_fin.";
    } else {
        // vérifier année
        $chkY = $conn->prepare("SELECT date_debut, date_fin FROM annee_academique WHERE id_annee=?");
        $chkY->bind_param("i", $id_annee_new);
        $chkY->execute();
        $yearRow = $chkY->get_result()->fetch_assoc();

        if (!$yearRow) {
            $err = "❌ Année académique invalide.";
        } else {
            $yStart = $yearRow['date_debut'];
            $yEnd   = $yearRow['date_fin'];
            if ($date_debut < $yStart || $date_fin > $yEnd) {
                $err = "❌ Les dates du semestre doivent être dans ($yStart → $yEnd).";
            } else {
                // éviter conflit unicité logique
                $check = $conn->prepare("
                    SELECT id_semestre FROM semestre
                    WHERE code=? AND ordre=? AND id_annee=? AND id_semestre<>?
                ");
                $check->bind_param("siii", $code, $ordre_new, $id_annee_new, $id_post);
                $check->execute();
                $dup = $check->get_result()->fetch_assoc();

                if ($dup) {
                    $err = "❌ Conflit : un autre semestre a déjà ce code + ordre dans cette année.";
                } else {
                    $stmt = $conn->prepare("
                        UPDATE semestre
                        SET code=?, ordre=?, date_debut=?, date_fin=?, id_annee=?
                        WHERE id_semestre=?
                    ");
                    $stmt->bind_param("sissii", $code, $ordre_new, $date_debut, $date_fin, $id_annee_new, $id_post);

                    if ($stmt->execute()) {
                        redirect("semestre.php?msg=edit_ok");
                    } else {
                        $err = "❌ Erreur de modification : " . h($conn->error);
                    }
                }
            }
        }
    }
}

// ------------------------------
// SUPPRIMER semestre (GET)
// Si FK ON DELETE CASCADE -> enseignement/resultat supprimés automatiquement
// ------------------------------
if ($action === 'delete' && $id > 0) {
    $stmt = $conn->prepare("DELETE FROM semestre WHERE id_semestre=?");
    $stmt->bind_param("i", $id);

    if ($stmt->execute()) {
        redirect("semestre.php?msg=del_ok");
    } else {
        $err = "❌ Erreur de suppression : " . h($conn->error);
    }
}

// ------------------------------
// Messages rapides
// ------------------------------
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'add_ok') $msg = "✅ Semestre ajouté avec succès.";
    if ($_GET['msg'] === 'edit_ok') $msg = "✅ Semestre modifié avec succès.";
    if ($_GET['msg'] === 'del_ok') $msg = "✅ Semestre supprimé (enseignements + résultats supprimés via cascade si FK).";
}

// ------------------------------
// VIEW: Détails semestre + enseignements + résultats
// ------------------------------
$sem = null;
$ens = null;
$resu = null;

if ($action === 'view' && $id > 0) {
    $stmt = $conn->prepare("
        SELECT s.*, a.libelle AS annee_libelle
        FROM semestre s
        JOIN annee_academique a ON a.id_annee = s.id_annee
        WHERE s.id_semestre=?
    ");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $sem = $stmt->get_result()->fetch_assoc();

    // Enseignements associés
    $stmt2 = $conn->prepare("
        SELECT e.id_enseignement, e.type, e.volume_horaire,
               m.code AS mod_code, m.intitule AS mod_intitule,
               en.nom AS ens_nom, en.prenom AS ens_prenom
        FROM enseignement e
        JOIN module m ON m.id_module = e.id_module
        JOIN enseignant en ON en.id_enseignant = e.id_enseignant
        WHERE e.id_semestre=?
        ORDER BY m.code ASC, e.type ASC
    ");
    $stmt2->bind_param("i", $id);
    $stmt2->execute();
    $ens = $stmt2->get_result();

    // Résultats associés (via inscription)
    $stmt3 = $conn->prepare("
        SELECT r.id_resultat, r.decision, r.mention,
               i.id_inscription, et.matricule, et.nom, et.prenom,
               f.code AS fil_code, a.libelle AS annee_lib
        FROM resultat r
        JOIN inscription i ON i.id_inscription = r.id_inscription
        JOIN etudiant et ON et.id_etudiant = i.id_etudiant
        JOIN filiere f ON f.id_filiere = i.id_filiere
        JOIN annee_academique a ON a.id_annee = i.id_annee
        WHERE r.id_semestre=?
        ORDER BY r.id_resultat DESC
    ");
    $stmt3->bind_param("i", $id);
    $stmt3->execute();
    $resu = $stmt3->get_result();
}

// ------------------------------
// VIEW: Edit load semestre
// ------------------------------
$editSem = null;
if ($action === 'edit' && $id > 0 && !isset($_POST['submit_edit'])) {
    $stmt = $conn->prepare("SELECT * FROM semestre WHERE id_semestre=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $editSem = $stmt->get_result()->fetch_assoc();
}

// ------------------------------
// LIST: récupérer liste + total (avec filtres)
// ------------------------------
$where = [];
$params = [];
$types = "";

if ($q !== "") {
    $where[] = "(s.code LIKE CONCAT('%', ?, '%'))";
    $params[] = $q;
    $types .= "s";
}
if ($id_annee !== null) {
    $where[] = "s.id_annee = ?";
    $params[] = $id_annee;
    $types .= "i";
}
if ($ordre !== null) {
    $where[] = "s.ordre = ?";
    $params[] = $ordre;
    $types .= "i";
}
if ($from !== "") {
    $where[] = "s.date_debut >= ?";
    $params[] = $from;
    $types .= "s";
}
if ($to !== "") {
    $where[] = "s.date_fin <= ?";
    $params[] = $to;
    $types .= "s";
}

$whereSql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

// Total
$sqlCount = "
    SELECT COUNT(*) AS total
    FROM semestre s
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
      s.*,
      a.libelle AS annee_libelle
    FROM semestre s
    JOIN annee_academique a ON a.id_annee = s.id_annee
    $whereSql
    ORDER BY a.date_debut DESC, s.ordre ASC, s.id_semestre DESC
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
<title>Gestion des semestres</title>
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
    .muted{color:#6b7280;font-size:13px}
</style>
</head>
<body>

<div class="nav">
    <a href="index.php">🏠 Accueil</a>
    <a href="etudiants.php">🎓 Étudiants</a>
    <a href="semestre.php">📚 Semestres</a>
    <a class="btn btn-gray" href="semestre.php?<?= h(buildQuery(['action'=>'export'])) ?>">⬇ Export CSV</a>
</div>

<div class="wrap">
    <h1>Gestion des semestres</h1>

    <?php if ($msg): ?><div class="msg ok"><?= h($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="msg bad"><?= h($err) ?></div><?php endif; ?>

    <?php if ($action === 'view' && $sem): ?>
        <div class="card">
            <div class="topbar">
                <h2>📌 Détails semestre</h2>
                <div>
                    <a class="btn btn-dark" href="semestre.php?<?= h(buildQuery(['action'=>'edit','id'=>$sem['id_semestre']])) ?>">✏ Modifier</a>
                    <a class="btn btn-gray" href="semestre.php">⬅ Retour</a>
                </div>
            </div>

            <p>
                <b>Code:</b> <?= h($sem['code']) ?>
                | <b>Ordre:</b> <?= (int)$sem['ordre'] ?>
                | <b>Année:</b> <?= h($sem['annee_libelle']) ?>
            </p>
            <p>
                <b>Date début:</b> <?= h($sem['date_debut']) ?>
                | <b>Date fin:</b> <?= h($sem['date_fin']) ?>
            </p>

            <h2>👨‍🏫 Enseignements associés</h2>
            <?php if ($ens && $ens->num_rows > 0): ?>
                <table>
                    <tr><th>ID</th><th>Module</th><th>Type</th><th>Volume (h)</th><th>Enseignant</th></tr>
                    <?php while($e = $ens->fetch_assoc()): ?>
                        <tr>
                            <td><?= (int)$e['id_enseignement'] ?></td>
                            <td><?= h($e['mod_intitule']) ?> (<?= h($e['mod_code']) ?>)</td>
                            <td><?= h($e['type']) ?></td>
                            <td><?= (int)$e['volume_horaire'] ?></td>
                            <td><?= h($e['ens_nom']) ?> <?= h($e['ens_prenom']) ?></td>
                        </tr>
                    <?php endwhile; ?>
                </table>
                <p class="muted">⚠ La suppression d’un semestre supprimera ces enseignements automatiquement (ON DELETE CASCADE).</p>
            <?php else: ?>
                <p class="muted">Aucun enseignement pour ce semestre.</p>
            <?php endif; ?>

            <h2>📊 Résultats associés</h2>
            <?php if ($resu && $resu->num_rows > 0): ?>
                <table>
                    <tr><th>ID</th><th>Inscription</th><th>Étudiant</th><th>Filière</th><th>Année</th><th>Décision</th><th>Mention</th></tr>
                    <?php while($r = $resu->fetch_assoc()): ?>
                        <tr>
                            <td><?= (int)$r['id_resultat'] ?></td>
                            <td><?= (int)$r['id_inscription'] ?></td>
                            <td><?= h($r['matricule']) ?> — <?= h($r['nom']) ?> <?= h($r['prenom']) ?></td>
                            <td><?= h($r['fil_code']) ?></td>
                            <td><?= h($r['annee_lib']) ?></td>
                            <td><?= h($r['decision']) ?></td>
                            <td><?= h($r['mention'] ?? '-') ?></td>
                        </tr>
                    <?php endwhile; ?>
                </table>
                <p class="muted">⚠ La suppression d’un semestre supprimera ces résultats automatiquement (ON DELETE CASCADE).</p>
            <?php else: ?>
                <p class="muted">Aucun résultat pour ce semestre.</p>
            <?php endif; ?>
        </div>

    <?php elseif ($action === 'edit' && $editSem): ?>
        <div class="card">
            <div class="topbar">
                <h2>✏ Modifier semestre</h2>
                <a class="btn btn-gray" href="semestre.php">⬅ Retour</a>
            </div>

            <form method="post" action="semestre.php?action=edit&id=<?= (int)$editSem['id_semestre'] ?>">
                <input type="hidden" name="id" value="<?= (int)$editSem['id_semestre'] ?>">

                <div class="row">
                    <div>
                        <label>Code *</label>
                        <input name="code" value="<?= h($editSem['code']) ?>" required>
                    </div>
                    <div>
                        <label>Ordre *</label>
                        <input type="number" min="1" name="ordre" value="<?= (int)$editSem['ordre'] ?>" required>
                    </div>
                </div>

                <div class="row">
                    <div>
                        <label>Date début *</label>
                        <input type="date" name="date_debut" value="<?= h($editSem['date_debut']) ?>" required>
                    </div>
                    <div>
                        <label>Date fin *</label>
                        <input type="date" name="date_fin" value="<?= h($editSem['date_fin']) ?>" required>
                    </div>
                </div>

                <label>Année académique *</label>
                <select name="id_annee" required>
                    <option value="">-- Choisir --</option>
                    <?php
                    // Requête fresh pour select (sinon $annees est déjà itéré ailleurs)
                    $annees2 = $conn->query("SELECT id_annee, libelle, date_debut, date_fin, statut FROM annee_academique ORDER BY date_debut DESC");
                    while($a = $annees2->fetch_assoc()):
                    ?>
                        <option value="<?= (int)$a['id_annee'] ?>" <?= ((int)$editSem['id_annee'] === (int)$a['id_annee']) ? 'selected' : '' ?>>
                            <?= h($a['libelle']) ?> (<?= h($a['statut']) ?>)
                        </option>
                    <?php endwhile; ?>
                </select>

                <button type="submit" name="submit_edit">Enregistrer</button>
                <p class="muted">Unicité logique contrôlée : même (code + ordre + année) interdit.</p>
            </form>
        </div>

    <?php else: ?>
        <div class="grid">
            <div class="card">
                <h2>➕ Ajouter un semestre</h2>
                <form method="post" action="semestre.php?action=add">
                    <div class="row">
                        <div>
                            <label>Code *</label>
                            <input name="code" placeholder="Ex: S1" required>
                        </div>
                        <div>
                            <label>Ordre *</label>
                            <input type="number" min="1" name="ordre" placeholder="Ex: 1" required>
                        </div>
                    </div>

                    <div class="row">
                        <div>
                            <label>Date début *</label>
                            <input type="date" name="date_debut" required>
                        </div>
                        <div>
                            <label>Date fin *</label>
                            <input type="date" name="date_fin" required>
                        </div>
                    </div>

                    <label>Année académique *</label>
                    <select name="id_annee" required>
                        <option value="">-- Choisir --</option>
                        <?php
                        // Attention: $annees est un resultset, il peut être consommé ailleurs.
                        // On relance une requête simple ici pour être sûr.
                        $anneesAdd = $conn->query("SELECT id_annee, libelle, statut FROM annee_academique ORDER BY date_debut DESC");
                        while($a = $anneesAdd->fetch_assoc()):
                        ?>
                            <option value="<?= (int)$a['id_annee'] ?>"><?= h($a['libelle']) ?> (<?= h($a['statut']) ?>)</option>
                        <?php endwhile; ?>
                    </select>

                    <button type="submit" name="submit_add">Ajouter</button>
                    <p class="muted">Les dates doivent être dans l’intervalle de l’année académique.</p>
                </form>
            </div>

            <div class="card">
                <h2>🔍 Recherche & filtres</h2>
                <form method="get" action="semestre.php">
                    <label>Recherche (code)</label>
                    <input name="q" value="<?= h($q) ?>" placeholder="Ex: S1, S2...">

                    <div class="row">
                        <div>
                            <label>Année académique</label>
                            <select name="id_annee">
                                <option value="">Toutes</option>
                                <?php
                                $anneesF = $conn->query("SELECT id_annee, libelle FROM annee_academique ORDER BY date_debut DESC");
                                while($a = $anneesF->fetch_assoc()):
                                ?>
                                    <option value="<?= (int)$a['id_annee'] ?>" <?= ($id_annee === (int)$a['id_annee']) ? 'selected' : '' ?>>
                                        <?= h($a['libelle']) ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div>
                            <label>Ordre</label>
                            <select name="ordre">
                                <option value="">Tous</option>
                                <option value="1" <?= ($ordre===1)?'selected':'' ?>>1</option>
                                <option value="2" <?= ($ordre===2)?'selected':'' ?>>2</option>
                                <option value="3" <?= ($ordre===3)?'selected':'' ?>>3</option>
                                <option value="4" <?= ($ordre===4)?'selected':'' ?>>4</option>
                            </select>
                        </div>
                    </div>

                    <div class="row">
                        <div>
                            <label>Du (date début ≥)</label>
                            <input type="date" name="from" value="<?= h($from) ?>">
                        </div>
                        <div>
                            <label>Au (date fin ≤)</label>
                            <input type="date" name="to" value="<?= h($to) ?>">
                        </div>
                    </div>

                    <button type="submit">Appliquer</button>
                    <p class="muted">Filtres: année, ordre, intervalle de dates.</p>
                </form>
            </div>
        </div>

        <div class="card" style="margin-top:16px;">
            <div class="topbar">
                <h2>📋 Liste des semestres</h2>
                <div class="muted">Total: <b><?= (int)$total ?></b></div>
            </div>

            <table>
                <tr>
                    <th>ID</th><th>Code</th><th>Ordre</th><th>Date début</th><th>Date fin</th><th>Année</th><th>Actions</th>
                </tr>

                <?php while($s = $list->fetch_assoc()): ?>
                    <tr>
                        <td><?= (int)$s['id_semestre'] ?></td>
                        <td><?= h($s['code']) ?></td>
                        <td><?= (int)$s['ordre'] ?></td>
                        <td><?= h($s['date_debut']) ?></td>
                        <td><?= h($s['date_fin']) ?></td>
                        <td><?= h($s['annee_libelle']) ?></td>
                        <td>
                            <a class="btn btn-dark" href="semestre.php?<?= h(buildQuery(['action'=>'view','id'=>$s['id_semestre']])) ?>">👁</a>
                            <a class="btn btn-gray" href="semestre.php?<?= h(buildQuery(['action'=>'edit','id'=>$s['id_semestre']])) ?>">✏</a>
                            <a class="btn btn-red"
                               href="semestre.php?<?= h(buildQuery(['action'=>'delete','id'=>$s['id_semestre']])) ?>"
                               onclick="return confirm('Supprimer ce semestre ? (Enseignements/Résultats supprimés via cascade)');">🗑</a>
                        </td>
                    </tr>
                <?php endwhile; ?>
            </table>

            <div class="pagination">
                <span class="muted">Page <?= (int)$page ?> / <?= (int)$totalPages ?></span>
                <?php if ($page > 1): ?>
                    <a class="btn btn-gray" href="semestre.php?<?= h(buildQuery(['page'=>$page-1])) ?>">◀</a>
                <?php endif; ?>
                <?php if ($page < $totalPages): ?>
                    <a class="btn btn-gray" href="semestre.php?<?= h(buildQuery(['page'=>$page+1])) ?>">▶</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

</body>
</html>
