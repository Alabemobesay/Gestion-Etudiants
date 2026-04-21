<?php
// modules.php — CRUD + recherche + filtres + détails + export + pagination
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once "db.php";

// ------------------------------
// Helpers
// ------------------------------
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function redirect($url = "modules.php") {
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

// Filtres / recherche
$q = trim($_GET['q'] ?? "");
$id_filiere = isset($_GET['id_filiere']) && $_GET['id_filiere'] !== "" ? (int)$_GET['id_filiere'] : null;
$credits = isset($_GET['credits']) && $_GET['credits'] !== "" ? (int)$_GET['credits'] : null;

// Pagination
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

// ------------------------------
// EXPORT CSV (bonus)
// ------------------------------
if ($action === 'export') {
    $where = [];
    $params = [];
    $types = "";

    if ($q !== "") {
        $where[] = "(m.code LIKE CONCAT('%', ?, '%') OR m.intitule LIKE CONCAT('%', ?, '%'))";
        $params = array_merge($params, [$q, $q]);
        $types .= "ss";
    }
    if ($id_filiere !== null) { $where[] = "m.id_filiere = ?"; $params[] = $id_filiere; $types .= "i"; }
    if ($credits !== null) { $where[] = "m.credits = ?"; $params[] = $credits; $types .= "i"; }

    $whereSql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

    $sql = "
        SELECT
          m.id_module, m.code, m.intitule, m.credits, m.coefficient,
          f.code AS filiere_code, f.intitule AS filiere_intitule
        FROM module m
        JOIN filiere f ON f.id_filiere = m.id_filiere
        $whereSql
        ORDER BY m.id_module DESC
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) { http_response_code(500); exit("Erreur SQL"); }
    if ($types !== "") $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="modules.csv"');

    $out = fopen('php://output', 'w');
    fputcsv($out, ["id_module","code","intitule","credits","coefficient","filiere_code","filiere_intitule"]);

    while ($row = $res->fetch_assoc()) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

// ------------------------------
// AJOUT module (POST)
// ------------------------------
if ($action === 'add' && isset($_POST['submit_add'])) {
    $code = trim($_POST['code'] ?? "");
    $intitule = trim($_POST['intitule'] ?? "");
    $credits_new = (int)($_POST['credits'] ?? 0);
    $coefficient_new = (int)($_POST['coefficient'] ?? 0);
    $id_filiere_new = (int)($_POST['id_filiere'] ?? 0);

    if ($code==="" || $intitule==="" || $credits_new<=0 || $coefficient_new<=0 || $id_filiere_new<=0) {
        $err = "❌ Champs obligatoires manquants ou invalides.";
    } else {
        // Vérifier unicité du code
        $check = $conn->prepare("SELECT id_module FROM module WHERE code=?");
        $check->bind_param("s", $code);
        $check->execute();
        $dup = $check->get_result()->fetch_assoc();

        if ($dup) {
            $err = "❌ Unicité violée : code du module déjà existant.";
        } else {
            // Vérifier filière existante
            $chkF = $conn->prepare("SELECT id_filiere FROM filiere WHERE id_filiere=?");
            $chkF->bind_param("i", $id_filiere_new);
            $chkF->execute();
            if (!$chkF->get_result()->fetch_assoc()) {
                $err = "❌ Filière invalide.";
            } else {
                $stmt = $conn->prepare("
                    INSERT INTO module (code, intitule, credits, coefficient, id_filiere)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->bind_param("ssiii", $code, $intitule, $credits_new, $coefficient_new, $id_filiere_new);
                if ($stmt->execute()) {
                    redirect("modules.php?msg=add_ok");
                } else {
                    $err = "❌ Erreur d'ajout : " . h($conn->error);
                }
            }
        }
    }
}

// ------------------------------
// MODIFIER module (POST)
// Autorisé: intitule, credits, coefficient, filiere
// Interdit: code (si tu veux, tu peux l'autoriser, mais ici on garde règle simple)
// ------------------------------
if ($action === 'edit' && isset($_POST['submit_edit'])) {
    $id_post = (int)($_POST['id'] ?? 0);
    $intitule = trim($_POST['intitule'] ?? "");
    $credits_new = (int)($_POST['credits'] ?? 0);
    $coefficient_new = (int)($_POST['coefficient'] ?? 0);
    $id_filiere_new = (int)($_POST['id_filiere'] ?? 0);

    if ($id_post<=0 || $intitule==="" || $credits_new<=0 || $coefficient_new<=0 || $id_filiere_new<=0) {
        $err = "❌ Champs invalides.";
    } else {
        // Vérifier filière existante
        $chkF = $conn->prepare("SELECT id_filiere FROM filiere WHERE id_filiere=?");
        $chkF->bind_param("i", $id_filiere_new);
        $chkF->execute();
        if (!$chkF->get_result()->fetch_assoc()) {
            $err = "❌ Filière invalide.";
        } else {
            $stmt = $conn->prepare("
                UPDATE module
                SET intitule=?, credits=?, coefficient=?, id_filiere=?
                WHERE id_module=?
            ");
            $stmt->bind_param("siiii", $intitule, $credits_new, $coefficient_new, $id_filiere_new, $id_post);
            if ($stmt->execute()) {
                redirect("modules.php?msg=edit_ok");
            } else {
                $err = "❌ Erreur de modification : " . h($conn->error);
            }
        }
    }
}

// ------------------------------
// SUPPRIMER module (GET)
// Cascade sur enseignement/note/absence si FK ON DELETE CASCADE côté tables liées
// (dans ton schéma: enseignement ON DELETE CASCADE, note ON DELETE CASCADE, absence ON DELETE CASCADE)
// ------------------------------
if ($action === 'delete' && $id > 0) {
    $stmt = $conn->prepare("DELETE FROM module WHERE id_module=?");
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) {
        redirect("modules.php?msg=del_ok");
    } else {
        $err = "❌ Erreur de suppression : " . h($conn->error);
    }
}

// ------------------------------
// Messages rapides
// ------------------------------
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'add_ok') $msg = "✅ Module ajouté avec succès.";
    if ($_GET['msg'] === 'edit_ok') $msg = "✅ Module modifié avec succès.";
    if ($_GET['msg'] === 'del_ok') $msg = "✅ Module supprimé (enseignements / notes / absences liés supprimés via cascade).";
}

// ------------------------------
// Données pour filtres (filières + liste crédits distincts)
// ------------------------------
$filieres = $conn->query("SELECT id_filiere, code, intitule FROM filiere ORDER BY intitule");
$creditsList = $conn->query("SELECT DISTINCT credits FROM module ORDER BY credits");

// ------------------------------
// VIEW: Détails module + enseignements associés
// ------------------------------
$module = null;
$enseignements = null;
if ($action === 'view' && $id > 0) {
    $stmt = $conn->prepare("
        SELECT m.*, f.code AS fil_code, f.intitule AS fil_intitule
        FROM module m
        JOIN filiere f ON f.id_filiere = m.id_filiere
        WHERE m.id_module=?
    ");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $module = $stmt->get_result()->fetch_assoc();

    $stmt2 = $conn->prepare("
        SELECT
            ens.id_enseignement, ens.type, ens.volume_horaire,
            e.nom AS ens_nom, e.prenom AS ens_prenom, e.grade,
            s.code AS sem_code, s.ordre AS sem_ordre,
            a.libelle AS annee_libelle
        FROM enseignement ens
        JOIN enseignant e ON e.id_enseignant = ens.id_enseignant
        JOIN semestre s ON s.id_semestre = ens.id_semestre
        JOIN annee_academique a ON a.id_annee = s.id_annee
        WHERE ens.id_module=?
        ORDER BY a.date_debut DESC, s.ordre ASC, ens.type ASC
    ");
    $stmt2->bind_param("i", $id);
    $stmt2->execute();
    $enseignements = $stmt2->get_result();
}

// ------------------------------
// VIEW: Edit load module
// ------------------------------
$editModule = null;
if ($action === 'edit' && $id > 0 && !isset($_POST['submit_edit'])) {
    $stmt = $conn->prepare("SELECT * FROM module WHERE id_module=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $editModule = $stmt->get_result()->fetch_assoc();
}

// ------------------------------
// LIST: récupérer liste + total (avec filtres)
// ------------------------------
$where = [];
$params = [];
$types = "";

if ($q !== "") {
    $where[] = "(m.code LIKE CONCAT('%', ?, '%') OR m.intitule LIKE CONCAT('%', ?, '%'))";
    $params = array_merge($params, [$q, $q]);
    $types .= "ss";
}
if ($id_filiere !== null) { $where[] = "m.id_filiere = ?"; $params[] = $id_filiere; $types .= "i"; }
if ($credits !== null) { $where[] = "m.credits = ?"; $params[] = $credits; $types .= "i"; }

$whereSql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

// Total
$sqlCount = "
    SELECT COUNT(*) AS total
    FROM module m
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
      m.*,
      f.intitule AS filiere,
      f.code AS filiere_code
    FROM module m
    JOIN filiere f ON f.id_filiere = m.id_filiere
    $whereSql
    ORDER BY m.id_module DESC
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

// Pour le formulaire add/edit: recharger filières (car $filieres est consommé par while)
$filieresForm = $conn->query("SELECT id_filiere, code, intitule FROM filiere ORDER BY intitule");
$filieresForm2 = $conn->query("SELECT id_filiere, code, intitule FROM filiere ORDER BY intitule");
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>Gestion des modules</title>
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
    <a href="modules.php">📚 Modules</a>
    <a class="btn btn-gray" href="modules.php?<?= h(buildQuery(['action'=>'export'])) ?>">⬇ Export CSV</a>
</div>

<div class="wrap">
    <h1>Gestion des modules</h1>

    <?php if ($msg): ?><div class="msg ok"><?= h($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="msg bad"><?= h($err) ?></div><?php endif; ?>

    <?php if ($action === 'view' && $module): ?>
        <div class="card">
            <div class="topbar">
                <h2>📌 Détails module</h2>
                <div>
                    <a class="btn btn-dark" href="modules.php?<?= h(buildQuery(['action'=>'edit','id'=>$module['id_module']])) ?>">✏ Modifier</a>
                    <a class="btn btn-gray" href="modules.php">⬅ Retour</a>
                </div>
            </div>

            <p><b>Code:</b> <?= h($module['code']) ?> | <b>Intitulé:</b> <?= h($module['intitule']) ?></p>
            <p><b>Crédits:</b> <?= (int)$module['credits'] ?> | <b>Coefficient:</b> <?= (int)$module['coefficient'] ?></p>
            <p><b>Filière:</b> <?= h($module['fil_intitule']) ?> (<?= h($module['fil_code']) ?>)</p>

            <h2>🧑‍🏫 Enseignements associés</h2>
            <?php if ($enseignements && $enseignements->num_rows > 0): ?>
                <table>
                    <tr>
                        <th>ID</th><th>Type</th><th>Volume</th><th>Enseignant</th><th>Semestre</th><th>Année</th>
                    </tr>
                    <?php while($r = $enseignements->fetch_assoc()): ?>
                        <tr>
                            <td><?= (int)$r['id_enseignement'] ?></td>
                            <td><?= h($r['type']) ?></td>
                            <td><?= (int)$r['volume_horaire'] ?> h</td>
                            <td><?= h($r['ens_nom']) ?> <?= h($r['ens_prenom']) ?><?= $r['grade'] ? " (" . h($r['grade']) . ")" : "" ?></td>
                            <td><?= h($r['sem_code']) ?> (Ordre <?= (int)$r['sem_ordre'] ?>)</td>
                            <td><?= h($r['annee_libelle']) ?></td>
                        </tr>
                    <?php endwhile; ?>
                </table>
                <p class="muted">⚠ La suppression d’un module supprimera ces enseignements (et aussi notes/absences liées) via cascade.</p>
            <?php else: ?>
                <p class="muted">Aucun enseignement pour ce module.</p>
            <?php endif; ?>
        </div>

    <?php elseif ($action === 'edit' && $editModule): ?>
        <div class="card">
            <div class="topbar">
                <h2>✏ Modifier module</h2>
                <a class="btn btn-gray" href="modules.php">⬅ Retour</a>
            </div>

            <p class="muted">Le code du module est en lecture seule (règle simple).</p>

            <form method="post" action="modules.php?action=edit&id=<?= (int)$editModule['id_module'] ?>">
                <input type="hidden" name="id" value="<?= (int)$editModule['id_module'] ?>">

                <div class="row">
                    <div>
                        <label>Code (lecture seule)</label>
                        <input value="<?= h($editModule['code']) ?>" disabled>
                    </div>
                    <div>
                        <label>Filière</label>
                        <select name="id_filiere" required>
                            <?php while($f = $filieresForm2->fetch_assoc()): ?>
                                <option value="<?= (int)$f['id_filiere'] ?>" <?= ((int)$editModule['id_filiere']===(int)$f['id_filiere'])?'selected':'' ?>>
                                    <?= h($f['intitule']) ?> (<?= h($f['code']) ?>)
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                </div>

                <label>Intitulé *</label>
                <input name="intitule" value="<?= h($editModule['intitule']) ?>" required>

                <div class="row">
                    <div>
                        <label>Crédits *</label>
                        <input type="number" min="1" name="credits" value="<?= (int)$editModule['credits'] ?>" required>
                    </div>
                    <div>
                        <label>Coefficient *</label>
                        <input type="number" min="1" name="coefficient" value="<?= (int)$editModule['coefficient'] ?>" required>
                    </div>
                </div>

                <button type="submit" name="submit_edit">Enregistrer</button>
            </form>
        </div>

    <?php else: ?>
        <div class="grid">
            <div class="card">
                <h2>➕ Ajouter un module</h2>
                <form method="post" action="modules.php?action=add">
                    <div class="row">
                        <div><label>Code *</label><input name="code" required placeholder="Ex: ALGO1"></div>
                        <div>
                            <label>Filière *</label>
                            <select name="id_filiere" required>
                                <option value="">Choisir...</option>
                                <?php while($f = $filieresForm->fetch_assoc()): ?>
                                    <option value="<?= (int)$f['id_filiere'] ?>">
                                        <?= h($f['intitule']) ?> (<?= h($f['code']) ?>)
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                    </div>

                    <label>Intitulé *</label>
                    <input name="intitule" required placeholder="Ex: Algorithmique">

                    <div class="row">
                        <div><label>Crédits *</label><input type="number" min="1" name="credits" required></div>
                        <div><label>Coefficient *</label><input type="number" min="1" name="coefficient" required></div>
                    </div>

                    <button type="submit" name="submit_add">Ajouter</button>
                    <p class="muted">L’unicité du <b>code</b> est vérifiée avant insertion.</p>
                </form>
            </div>

            <div class="card">
                <h2>🔍 Recherche & filtres</h2>
                <form method="get" action="modules.php">
                    <label>Recherche (code, intitulé)</label>
                    <input name="q" value="<?= h($q) ?>" placeholder="Ex: ALGO, Base, Web...">

                    <div class="row">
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
                        <div>
                            <label>Crédits</label>
                            <select name="credits">
                                <option value="">Tous</option>
                                <?php while($c = $creditsList->fetch_assoc()): ?>
                                    <option value="<?= (int)$c['credits'] ?>" <?= ($credits===(int)$c['credits'])?'selected':'' ?>>
                                        <?= (int)$c['credits'] ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                    </div>

                    <button type="submit">Appliquer</button>
                    <p class="muted">Filtres: filière + crédits.</p>
                </form>
            </div>
        </div>

        <div class="card" style="margin-top:16px;">
            <div class="topbar">
                <h2>📋 Liste des modules</h2>
                <div class="muted">Total: <b><?= (int)$total ?></b></div>
            </div>

            <table>
                <tr>
                    <th>ID</th><th>Code</th><th>Intitulé</th><th>Crédits</th><th>Coeff</th><th>Filière</th><th>Actions</th>
                </tr>

                <?php while($m = $list->fetch_assoc()): ?>
                    <tr>
                        <td><?= (int)$m['id_module'] ?></td>
                        <td><?= h($m['code']) ?></td>
                        <td><?= h($m['intitule']) ?></td>
                        <td><?= (int)$m['credits'] ?></td>
                        <td><?= (int)$m['coefficient'] ?></td>
                        <td><?= h($m['filiere']) ?> (<?= h($m['filiere_code']) ?>)</td>
                        <td>
                            <a class="btn btn-dark" href="modules.php?<?= h(buildQuery(['action'=>'view','id'=>$m['id_module']])) ?>">👁</a>
                            <a class="btn btn-gray" href="modules.php?<?= h(buildQuery(['action'=>'edit','id'=>$m['id_module']])) ?>">✏</a>
                            <a class="btn btn-red"
                               href="modules.php?<?= h(buildQuery(['action'=>'delete','id'=>$m['id_module']])) ?>"
                               onclick="return confirm('Supprimer ce module ? (enseignements/notes/absences supprimés via cascade)');">🗑</a>
                        </td>
                    </tr>
                <?php endwhile; ?>
            </table>

            <div class="pagination">
                <span class="muted">Page <?= (int)$page ?> / <?= (int)$totalPages ?></span>
                <?php if ($page > 1): ?>
                    <a class="btn btn-gray" href="modules.php?<?= h(buildQuery(['page'=>$page-1])) ?>">◀</a>
                <?php endif; ?>
                <?php if ($page < $totalPages): ?>
                    <a class="btn btn-gray" href="modules.php?<?= h(buildQuery(['page'=>$page+1])) ?>">▶</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

</body>
</html>
