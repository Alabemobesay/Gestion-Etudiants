<?php
// enseignants.php — CRUD + recherche + filtres + détails + export + pagination
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once "db.php";

// ------------------------------
// Helpers
// ------------------------------
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function redirect($url = "enseignants.php") {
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
$statut = trim($_GET['statut'] ?? "");
$grade = trim($_GET['grade'] ?? "");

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
        $where[] = "(e.nom LIKE CONCAT('%', ?, '%')
                 OR e.prenom LIKE CONCAT('%', ?, '%')
                 OR e.grade LIKE CONCAT('%', ?, '%')
                 OR e.specialite LIKE CONCAT('%', ?, '%'))";
        $params = array_merge($params, [$q,$q,$q,$q]);
        $types .= "ssss";
    }
    if ($statut !== "") { $where[] = "e.statut = ?"; $params[] = $statut; $types .= "s"; }
    if ($grade !== "")  { $where[] = "e.grade = ?";  $params[] = $grade;  $types .= "s"; }

    $whereSql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

    $sql = "
        SELECT
          e.id_enseignant, e.nom, e.prenom, e.grade, e.specialite, e.statut
        FROM enseignant e
        $whereSql
        ORDER BY e.id_enseignant DESC
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) { http_response_code(500); exit("Erreur SQL"); }
    if ($types !== "") $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="enseignants.csv"');

    $out = fopen('php://output', 'w');
    fputcsv($out, ["id_enseignant","nom","prenom","grade","specialite","statut"]);
    while ($row = $res->fetch_assoc()) fputcsv($out, $row);
    fclose($out);
    exit;
}

// ------------------------------
// AJOUT enseignant (POST)
// ------------------------------
if ($action === 'add' && isset($_POST['submit_add'])) {
    $nom = trim($_POST['nom'] ?? "");
    $prenom = trim($_POST['prenom'] ?? "");
    $grade_in = trim($_POST['grade'] ?? "");
    $specialite = trim($_POST['specialite'] ?? "");
    $statut_in = trim($_POST['statut'] ?? "Actif");

    if ($nom === "" || $prenom === "") {
        $err = "❌ Champs obligatoires manquants (nom, prénom).";
    } else {
        // statut contrôlé
        if (!in_array($statut_in, ["Actif","Suspendu"], true)) {
            $err = "❌ Statut invalide.";
        } else {
            $stmt = $conn->prepare("
                INSERT INTO enseignant (nom, prenom, grade, specialite, statut)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("sssss", $nom, $prenom, $grade_in, $specialite, $statut_in);

            if ($stmt->execute()) {
                redirect("enseignants.php?msg=add_ok");
            } else {
                $err = "❌ Erreur d'ajout : " . h($conn->error);
            }
        }
    }
}

// ------------------------------
// MODIFIER enseignant (POST)
// Autorisé: nom/prenom/grade/specialite/statut
// ------------------------------
if ($action === 'edit' && isset($_POST['submit_edit'])) {
    $id_post = (int)($_POST['id'] ?? 0);
    $nom = trim($_POST['nom'] ?? "");
    $prenom = trim($_POST['prenom'] ?? "");
    $grade_in = trim($_POST['grade'] ?? "");
    $specialite = trim($_POST['specialite'] ?? "");
    $statut_new = trim($_POST['statut'] ?? "");

    if ($id_post <= 0) {
        $err = "❌ ID invalide.";
    } elseif ($nom === "" || $prenom === "") {
        $err = "❌ Nom et prénom obligatoires.";
    } elseif (!in_array($statut_new, ["Actif","Suspendu"], true)) {
        $err = "❌ Statut invalide.";
    } else {
        $stmt = $conn->prepare("
            UPDATE enseignant
            SET nom=?, prenom=?, grade=?, specialite=?, statut=?
            WHERE id_enseignant=?
        ");
        $stmt->bind_param("sssssi", $nom, $prenom, $grade_in, $specialite, $statut_new, $id_post);

        if ($stmt->execute()) {
            redirect("enseignants.php?msg=edit_ok");
        } else {
            $err = "❌ Erreur de modification : " . h($conn->error);
        }
    }
}

// ------------------------------
// SUPPRIMER enseignant (GET)
// IMPORTANT: ta FK enseignement->enseignant n'est pas ON DELETE CASCADE,
// donc on supprime d'abord les enseignements liés.
// ------------------------------
if ($action === 'delete' && $id > 0) {
    $conn->begin_transaction();
    try {
        // supprimer enseignements liés
        $stmt1 = $conn->prepare("DELETE FROM enseignement WHERE id_enseignant=?");
        $stmt1->bind_param("i", $id);
        $stmt1->execute();

        // supprimer l'enseignant
        $stmt2 = $conn->prepare("DELETE FROM enseignant WHERE id_enseignant=?");
        $stmt2->bind_param("i", $id);
        $stmt2->execute();

        $conn->commit();
        redirect("enseignants.php?msg=del_ok");
    } catch (Throwable $e) {
        $conn->rollback();
        $err = "❌ Erreur de suppression : " . h($e->getMessage());
    }
}

// ------------------------------
// Messages rapides
// ------------------------------
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'add_ok') $msg = "✅ Enseignant ajouté avec succès.";
    if ($_GET['msg'] === 'edit_ok') $msg = "✅ Enseignant modifié avec succès.";
    if ($_GET['msg'] === 'del_ok') $msg = "✅ Enseignant supprimé (enseignements liés supprimés).";
}

// ------------------------------
// Données pour filtres (liste des grades distincts)
// ------------------------------
$gradesRes = $conn->query("
    SELECT DISTINCT grade
    FROM enseignant
    WHERE grade IS NOT NULL AND grade <> ''
    ORDER BY grade
");

// ------------------------------
// VIEW: Détails enseignant + enseignements
// ------------------------------
$teacher = null;
$enseignements = null;

if ($action === 'view' && $id > 0) {
    $stmt = $conn->prepare("SELECT * FROM enseignant WHERE id_enseignant=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $teacher = $stmt->get_result()->fetch_assoc();

    // enseignements associés (module, filière, semestre, année)
    $stmt2 = $conn->prepare("
        SELECT
            en.id_enseignement,
            en.type,
            en.volume_horaire,
            m.code AS mod_code,
            m.intitule AS mod_intitule,
            f.code AS fil_code,
            f.intitule AS fil_intitule,
            s.code AS sem_code,
            s.ordre AS sem_ordre,
            a.libelle AS annee_libelle
        FROM enseignement en
        JOIN module m ON m.id_module = en.id_module
        JOIN filiere f ON f.id_filiere = m.id_filiere
        JOIN semestre s ON s.id_semestre = en.id_semestre
        JOIN annee_academique a ON a.id_annee = s.id_annee
        WHERE en.id_enseignant = ?
        ORDER BY a.date_debut DESC, s.ordre ASC, m.intitule ASC, en.type ASC
    ");
    $stmt2->bind_param("i", $id);
    $stmt2->execute();
    $enseignements = $stmt2->get_result();
}

// ------------------------------
// VIEW: Edit load teacher
// ------------------------------
$editTeacher = null;
if ($action === 'edit' && $id > 0 && !isset($_POST['submit_edit'])) {
    $stmt = $conn->prepare("SELECT * FROM enseignant WHERE id_enseignant=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $editTeacher = $stmt->get_result()->fetch_assoc();
}

// ------------------------------
// LIST: récupérer liste + total (avec filtres)
// + petit enrichissement: nb enseignements
// ------------------------------
$where = [];
$params = [];
$types = "";

if ($q !== "") {
    $where[] = "(e.nom LIKE CONCAT('%', ?, '%')
             OR e.prenom LIKE CONCAT('%', ?, '%')
             OR e.grade LIKE CONCAT('%', ?, '%')
             OR e.specialite LIKE CONCAT('%', ?, '%'))";
    $params = array_merge($params, [$q,$q,$q,$q]);
    $types .= "ssss";
}
if ($statut !== "") { $where[] = "e.statut = ?"; $params[] = $statut; $types .= "s"; }
if ($grade !== "")  { $where[] = "e.grade = ?";  $params[] = $grade;  $types .= "s"; }

$whereSql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

// Total
$sqlCount = "
    SELECT COUNT(*) AS total
    FROM enseignant e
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
      e.*,
      COUNT(en.id_enseignement) AS nb_enseignements
    FROM enseignant e
    LEFT JOIN enseignement en ON en.id_enseignant = e.id_enseignant
    $whereSql
    GROUP BY e.id_enseignant
    ORDER BY e.id_enseignant DESC
    LIMIT ? OFFSET ?
";
$stmtL = $conn->prepare($sqlList);
if (!$stmtL) { $err = "❌ Erreur SQL : " . h($conn->error); }

$typesList = $types . "ii";
$paramsList = array_merge($params, [$perPage, $offset]);
$stmtL->bind_param($typesList, ...$paramsList);
$stmtL->execute();
$list = $stmtL->get_result();

// Helper pour garder filtres dans les liens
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
<title>Gestion des enseignants</title>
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
    .b-actif{background:#e8fff2;color:#0f7a3a}
    .b-susp{background:#fff3e6;color:#9a4d00}
    .muted{color:#6b7280;font-size:13px}
</style>
</head>
<body>

<div class="nav">
    <a href="index.php">🏠 Accueil</a>
    <a href="enseignants.php">👨‍🏫 Enseignants</a>
    <a class="btn btn-gray" href="enseignants.php?<?= h(buildQuery(['action'=>'export'])) ?>">⬇ Export CSV</a>
</div>

<div class="wrap">
    <h1>Gestion des enseignants</h1>

    <?php if ($msg): ?><div class="msg ok"><?= h($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="msg bad"><?= h($err) ?></div><?php endif; ?>

    <?php if ($action === 'view' && $teacher): ?>
        <div class="card">
            <div class="topbar">
                <h2>📌 Détails enseignant</h2>
                <div>
                    <a class="btn btn-dark" href="enseignants.php?<?= h(buildQuery(['action'=>'edit','id'=>$teacher['id_enseignant']])) ?>">✏ Modifier</a>
                    <a class="btn btn-gray" href="enseignants.php">⬅ Retour</a>
                </div>
            </div>

            <p><b>Nom:</b> <?= h($teacher['nom']) ?> <?= h($teacher['prenom']) ?></p>
            <p><b>Grade:</b> <?= h($teacher['grade'] ?? '-') ?> | <b>Spécialité:</b> <?= h($teacher['specialite'] ?? '-') ?> |
                <b>Statut:</b>
                <?php if ($teacher['statut']==='Actif'): ?>
                    <span class="badge b-actif">Actif</span>
                <?php else: ?>
                    <span class="badge b-susp">Suspendu</span>
                <?php endif; ?>
            </p>

            <h2>📚 Enseignements associés</h2>
            <?php if ($enseignements && $enseignements->num_rows > 0): ?>
                <table>
                    <tr>
                        <th>ID</th><th>Type</th><th>VH</th>
                        <th>Module</th><th>Filière</th><th>Semestre</th><th>Année</th>
                    </tr>
                    <?php while($en = $enseignements->fetch_assoc()): ?>
                        <tr>
                            <td><?= (int)$en['id_enseignement'] ?></td>
                            <td><?= h($en['type']) ?></td>
                            <td><?= h($en['volume_horaire']) ?></td>
                            <td><?= h($en['mod_intitule']) ?> (<?= h($en['mod_code']) ?>)</td>
                            <td><?= h($en['fil_intitule']) ?> (<?= h($en['fil_code']) ?>)</td>
                            <td><?= h($en['sem_code']) ?> (ordre <?= h($en['sem_ordre']) ?>)</td>
                            <td><?= h($en['annee_libelle']) ?></td>
                        </tr>
                    <?php endwhile; ?>
                </table>
                <p class="muted">⚠ La suppression d’un enseignant supprimera d’abord ses enseignements (suppression manuelle dans ce fichier).</p>
            <?php else: ?>
                <p class="muted">Aucun enseignement associé à cet enseignant.</p>
            <?php endif; ?>
        </div>

    <?php elseif ($action === 'edit' && $editTeacher): ?>
        <div class="card">
            <div class="topbar">
                <h2>✏ Modifier enseignant</h2>
                <a class="btn btn-gray" href="enseignants.php">⬅ Retour</a>
            </div>

            <form method="post" action="enseignants.php?action=edit&id=<?= (int)$editTeacher['id_enseignant'] ?>">
                <input type="hidden" name="id" value="<?= (int)$editTeacher['id_enseignant'] ?>">

                <div class="row">
                    <div>
                        <label>Nom *</label>
                        <input name="nom" value="<?= h($editTeacher['nom']) ?>" required>
                    </div>
                    <div>
                        <label>Prénom *</label>
                        <input name="prenom" value="<?= h($editTeacher['prenom']) ?>" required>
                    </div>
                </div>

                <div class="row">
                    <div>
                        <label>Grade</label>
                        <input name="grade" value="<?= h($editTeacher['grade']) ?>">
                    </div>
                    <div>
                        <label>Spécialité</label>
                        <input name="specialite" value="<?= h($editTeacher['specialite']) ?>">
                    </div>
                </div>

                <label>Statut</label>
                <select name="statut">
                    <option <?= $editTeacher['statut']==='Actif'?'selected':'' ?>>Actif</option>
                    <option <?= $editTeacher['statut']==='Suspendu'?'selected':'' ?>>Suspendu</option>
                </select>

                <button type="submit" name="submit_edit">Enregistrer</button>
            </form>
        </div>

    <?php else: ?>
        <div class="grid">
            <div class="card">
                <h2>➕ Ajouter un enseignant</h2>
                <form method="post" action="enseignants.php?action=add">
                    <div class="row">
                        <div><label>Nom *</label><input name="nom" required></div>
                        <div><label>Prénom *</label><input name="prenom" required></div>
                    </div>

                    <div class="row">
                        <div><label>Grade</label><input name="grade" placeholder="Ex: Professeur, Vacataire..."></div>
                        <div><label>Spécialité</label><input name="specialite" placeholder="Ex: Informatique, BD..."></div>
                    </div>

                    <label>Statut</label>
                    <select name="statut">
                        <option selected>Actif</option>
                        <option>Suspendu</option>
                    </select>

                    <button type="submit" name="submit_add">Ajouter</button>
                    <p class="muted">Les champs obligatoires sont : Nom, Prénom.</p>
                </form>
            </div>

            <div class="card">
                <h2>🔍 Recherche & filtres</h2>
                <form method="get" action="enseignants.php">
                    <label>Recherche (nom, prénom, grade, spécialité)</label>
                    <input name="q" value="<?= h($q) ?>" placeholder="Ex: Bennani, Professeur, Bases de donnees...">

                    <div class="row">
                        <div>
                            <label>Statut</label>
                            <select name="statut">
                                <option value="">Tous</option>
                                <option <?= $statut==='Actif'?'selected':'' ?>>Actif</option>
                                <option <?= $statut==='Suspendu'?'selected':'' ?>>Suspendu</option>
                            </select>
                        </div>

                        <div>
                            <label>Grade</label>
                            <select name="grade">
                                <option value="">Tous</option>
                                <?php if ($gradesRes): ?>
                                    <?php while($g = $gradesRes->fetch_assoc()): ?>
                                        <?php $gv = trim($g['grade'] ?? ""); if ($gv==="") continue; ?>
                                        <option value="<?= h($gv) ?>" <?= ($grade===$gv)?'selected':'' ?>>
                                            <?= h($gv) ?>
                                        </option>
                                    <?php endwhile; ?>
                                <?php endif; ?>
                            </select>
                        </div>
                    </div>

                    <button type="submit">Appliquer</button>
                    <p class="muted">La recherche fonctionne sur nom/prénom/grade/spécialité.</p>
                </form>
            </div>
        </div>

        <div class="card" style="margin-top:16px;">
            <div class="topbar">
                <h2>📋 Liste des enseignants</h2>
                <div class="muted">Total: <b><?= (int)$total ?></b></div>
            </div>

            <table>
                <tr>
                    <th>ID</th><th>Nom</th><th>Prénom</th>
                    <th>Grade</th><th>Spécialité</th><th>Statut</th>
                    <th>Enseignements</th><th>Actions</th>
                </tr>

                <?php while($e = $list->fetch_assoc()): ?>
                    <tr>
                        <td><?= (int)$e['id_enseignant'] ?></td>
                        <td><?= h($e['nom']) ?></td>
                        <td><?= h($e['prenom']) ?></td>
                        <td><?= h($e['grade'] ?? '-') ?></td>
                        <td><?= h($e['specialite'] ?? '-') ?></td>
                        <td>
                            <?php if ($e['statut']==='Actif'): ?>
                                <span class="badge b-actif">Actif</span>
                            <?php else: ?>
                                <span class="badge b-susp">Suspendu</span>
                            <?php endif; ?>
                        </td>
                        <td><?= (int)($e['nb_enseignements'] ?? 0) ?></td>
                        <td>
                            <a class="btn btn-dark" href="enseignants.php?<?= h(buildQuery(['action'=>'view','id'=>$e['id_enseignant']])) ?>">👁</a>
                            <a class="btn btn-gray" href="enseignants.php?<?= h(buildQuery(['action'=>'edit','id'=>$e['id_enseignant']])) ?>">✏</a>
                            <a class="btn btn-red"
                               href="enseignants.php?<?= h(buildQuery(['action'=>'delete','id'=>$e['id_enseignant']])) ?>"
                               onclick="return confirm('Supprimer cet enseignant ? (Ses enseignements seront aussi supprimés)');">🗑</a>
                        </td>
                    </tr>
                <?php endwhile; ?>
            </table>

            <div class="pagination">
                <span class="muted">Page <?= (int)$page ?> / <?= (int)$totalPages ?></span>
                <?php if ($page > 1): ?>
                    <a class="btn btn-gray" href="enseignants.php?<?= h(buildQuery(['page'=>$page-1])) ?>">◀</a>
                <?php endif; ?>
                <?php if ($page < $totalPages): ?>
                    <a class="btn btn-gray" href="enseignants.php?<?= h(buildQuery(['page'=>$page+1])) ?>">▶</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

</body>
</html>
