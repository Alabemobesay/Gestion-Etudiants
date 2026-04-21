<?php
// filieres.php — CRUD + recherche + filtres + détails + export + pagination
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once "db.php";

// ------------------------------
// Helpers
// ------------------------------
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function redirect($url = "filieres.php") {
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

// Recherche + filtres
$q = trim($_GET['q'] ?? "");
$niveau = trim($_GET['niveau'] ?? "");
$type = trim($_GET['type'] ?? "");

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
        $where[] = "(f.code LIKE CONCAT('%', ?, '%')
                 OR f.intitule LIKE CONCAT('%', ?, '%'))";
        $params = array_merge($params, [$q, $q]);
        $types .= "ss";
    }
    if ($niveau !== "") { $where[] = "f.niveau = ?"; $params[] = $niveau; $types .= "s"; }
    if ($type !== "") { $where[] = "f.type = ?"; $params[] = $type; $types .= "s"; }

    $whereSql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

    $sql = "
        SELECT f.id_filiere, f.code, f.intitule, f.niveau, f.duree, f.type
        FROM filiere f
        $whereSql
        ORDER BY f.id_filiere DESC
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) { http_response_code(500); exit("Erreur SQL"); }
    if ($types !== "") $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="filieres.csv"');

    $out = fopen('php://output', 'w');
    fputcsv($out, ["id_filiere","code","intitule","niveau","duree","type"]);
    while ($row = $res->fetch_assoc()) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

// ------------------------------
// AJOUT filière (POST)
// ------------------------------
if ($action === 'add' && isset($_POST['submit_add'])) {
    $code = trim($_POST['code'] ?? "");
    $intitule = trim($_POST['intitule'] ?? "");
    $niveau_post = trim($_POST['niveau'] ?? "");
    $duree = (int)($_POST['duree'] ?? 0);
    $type_post = trim($_POST['type'] ?? "");

    // validations simples
    $niveaux_ok = ["Licence","Master","Doctorat","Autre"];
    $types_ok = ["Generale","Professionnelle","Autre"];

    if ($code==="" || $intitule==="" || $niveau_post==="" || $duree<=0 || $type_post==="") {
        $err = "❌ Champs obligatoires manquants.";
    } elseif (!in_array($niveau_post, $niveaux_ok, true)) {
        $err = "❌ Niveau invalide.";
    } elseif (!in_array($type_post, $types_ok, true)) {
        $err = "❌ Type invalide.";
    } else {
        // Unicité code
        $check = $conn->prepare("SELECT id_filiere FROM filiere WHERE code=?");
        $check->bind_param("s", $code);
        $check->execute();
        $dup = $check->get_result()->fetch_assoc();

        if ($dup) {
            $err = "❌ Code déjà existant (unicité violée).";
        } else {
            $stmt = $conn->prepare("
                INSERT INTO filiere (code, intitule, niveau, duree, type)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("sssis", $code, $intitule, $niveau_post, $duree, $type_post);

            if ($stmt->execute()) {
                redirect("filieres.php?msg=add_ok");
            } else {
                $err = "❌ Erreur d'ajout : " . h($conn->error);
            }
        }
    }
}

// ------------------------------
// MODIFIER filière (POST)
// Autorisé: intitule / niveau / duree / type
// Interdit: code (option projet, tu peux l'autoriser si tu veux)
// ------------------------------
if ($action === 'edit' && isset($_POST['submit_edit'])) {
    $id_post = (int)($_POST['id'] ?? 0);
    $intitule = trim($_POST['intitule'] ?? "");
    $niveau_post = trim($_POST['niveau'] ?? "");
    $duree = (int)($_POST['duree'] ?? 0);
    $type_post = trim($_POST['type'] ?? "");

    $niveaux_ok = ["Licence","Master","Doctorat","Autre"];
    $types_ok = ["Generale","Professionnelle","Autre"];

    if ($id_post <= 0) {
        $err = "❌ ID invalide.";
    } elseif ($intitule==="" || $niveau_post==="" || $duree<=0 || $type_post==="") {
        $err = "❌ Champs obligatoires manquants.";
    } elseif (!in_array($niveau_post, $niveaux_ok, true)) {
        $err = "❌ Niveau invalide.";
    } elseif (!in_array($type_post, $types_ok, true)) {
        $err = "❌ Type invalide.";
    } else {
        $stmt = $conn->prepare("
            UPDATE filiere
            SET intitule=?, niveau=?, duree=?, type=?
            WHERE id_filiere=?
        ");
        $stmt->bind_param("ssisi", $intitule, $niveau_post, $duree, $type_post, $id_post);

        if ($stmt->execute()) {
            redirect("filieres.php?msg=edit_ok");
        } else {
            $err = "❌ Erreur de modification : " . h($conn->error);
        }
    }
}

// ------------------------------
// SUPPRIMER filière (GET)
// Attention: inscription -> filiere (pas ON DELETE CASCADE)
// Donc: si utilisée par inscription => bloquer suppression
// module -> filiere a ON DELETE CASCADE (OK)
// ------------------------------
if ($action === 'delete' && $id > 0) {
    // vérif usage dans inscription
    $chk = $conn->prepare("SELECT COUNT(*) AS c FROM inscription WHERE id_filiere=?");
    $chk->bind_param("i", $id);
    $chk->execute();
    $c = (int)($chk->get_result()->fetch_assoc()['c'] ?? 0);

    if ($c > 0) {
        $err = "❌ Impossible de supprimer : filière utilisée dans des inscriptions ($c).";
    } else {
        $stmt = $conn->prepare("DELETE FROM filiere WHERE id_filiere=?");
        $stmt->bind_param("i", $id);

        if ($stmt->execute()) {
            redirect("filieres.php?msg=del_ok");
        } else {
            $err = "❌ Erreur de suppression : " . h($conn->error);
        }
    }
}

// ------------------------------
// Messages rapides
// ------------------------------
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'add_ok') $msg = "✅ Filière ajoutée avec succès.";
    if ($_GET['msg'] === 'edit_ok') $msg = "✅ Filière modifiée avec succès.";
    if ($_GET['msg'] === 'del_ok') $msg = "✅ Filière supprimée (modules supprimés via cascade).";
}

// ------------------------------
// Options filtres (distinct)
// ------------------------------
$niveaux = $conn->query("SELECT DISTINCT niveau FROM filiere ORDER BY niveau");
$types = $conn->query("SELECT DISTINCT type FROM filiere ORDER BY type");

// ------------------------------
// VIEW: Détails filière + stats (modules, inscriptions)
// ------------------------------
$filiere = null;
$modules = null;
$stats = ["modules"=>0, "inscriptions"=>0];

if ($action === 'view' && $id > 0) {
    $stmt = $conn->prepare("SELECT * FROM filiere WHERE id_filiere=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $filiere = $stmt->get_result()->fetch_assoc();

    if ($filiere) {
        // modules de la filière
        $stmtM = $conn->prepare("
            SELECT id_module, code, intitule, credits, coefficient
            FROM module
            WHERE id_filiere=?
            ORDER BY id_module DESC
        ");
        $stmtM->bind_param("i", $id);
        $stmtM->execute();
        $modules = $stmtM->get_result();

        // stats
        $stmtS1 = $conn->prepare("SELECT COUNT(*) AS c FROM module WHERE id_filiere=?");
        $stmtS1->bind_param("i", $id);
        $stmtS1->execute();
        $stats["modules"] = (int)($stmtS1->get_result()->fetch_assoc()['c'] ?? 0);

        $stmtS2 = $conn->prepare("SELECT COUNT(*) AS c FROM inscription WHERE id_filiere=?");
        $stmtS2->bind_param("i", $id);
        $stmtS2->execute();
        $stats["inscriptions"] = (int)($stmtS2->get_result()->fetch_assoc()['c'] ?? 0);
    }
}

// ------------------------------
// VIEW: Edit load filiere
// ------------------------------
$editFiliere = null;
if ($action === 'edit' && $id > 0 && !isset($_POST['submit_edit'])) {
    $stmt = $conn->prepare("SELECT * FROM filiere WHERE id_filiere=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $editFiliere = $stmt->get_result()->fetch_assoc();
}

// ------------------------------
// LIST: récupérer liste + total (avec filtres)
// + on affiche un résumé: nb modules, nb inscriptions
// ------------------------------
$where = [];
$params = [];
$typesBind = "";

if ($q !== "") {
    $where[] = "(f.code LIKE CONCAT('%', ?, '%')
             OR f.intitule LIKE CONCAT('%', ?, '%'))";
    $params = array_merge($params, [$q,$q]);
    $typesBind .= "ss";
}
if ($niveau !== "") { $where[] = "f.niveau = ?"; $params[] = $niveau; $typesBind .= "s"; }
if ($type !== "") { $where[] = "f.type = ?"; $params[] = $type; $typesBind .= "s"; }

$whereSql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

// Total
$sqlCount = "SELECT COUNT(*) AS total FROM filiere f $whereSql";
$stmtC = $conn->prepare($sqlCount);
if ($typesBind !== "") $stmtC->bind_param($typesBind, ...$params);
$stmtC->execute();
$total = (int)($stmtC->get_result()->fetch_assoc()['total'] ?? 0);
$totalPages = max(1, (int)ceil($total / $perPage));

// Liste
$sqlList = "
    SELECT
      f.*,
      (SELECT COUNT(*) FROM module m WHERE m.id_filiere = f.id_filiere) AS nb_modules,
      (SELECT COUNT(*) FROM inscription i WHERE i.id_filiere = f.id_filiere) AS nb_inscriptions
    FROM filiere f
    $whereSql
    ORDER BY f.id_filiere DESC
    LIMIT ? OFFSET ?
";
$stmtL = $conn->prepare($sqlList);
if (!$stmtL) { $err = "❌ Erreur SQL : " . h($conn->error); }

$typesList = $typesBind . "ii";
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
<title>Gestion des filières</title>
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
    <a href="filieres.php">📚 Filières</a>
    <a class="btn btn-gray" href="filieres.php?<?= h(buildQuery(['action'=>'export'])) ?>">⬇ Export CSV</a>
</div>

<div class="wrap">
    <h1>Gestion des filières</h1>

    <?php if ($msg): ?><div class="msg ok"><?= h($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="msg bad"><?= h($err) ?></div><?php endif; ?>

    <?php if ($action === 'view' && $filiere): ?>
        <div class="card">
            <div class="topbar">
                <h2>📌 Détails filière</h2>
                <div>
                    <a class="btn btn-dark" href="filieres.php?<?= h(buildQuery(['action'=>'edit','id'=>$filiere['id_filiere']])) ?>">✏ Modifier</a>
                    <a class="btn btn-gray" href="filieres.php">⬅ Retour</a>
                </div>
            </div>

            <p><b>Code:</b> <?= h($filiere['code']) ?> | <b>Intitulé:</b> <?= h($filiere['intitule']) ?></p>
            <p><b>Niveau:</b> <?= h($filiere['niveau']) ?> | <b>Durée:</b> <?= (int)$filiere['duree'] ?> ans | <b>Type:</b> <?= h($filiere['type']) ?></p>

            <p class="muted">
                📊 Modules: <b><?= (int)$stats["modules"] ?></b> — Inscriptions: <b><?= (int)$stats["inscriptions"] ?></b>
            </p>

            <h2>📘 Modules de la filière</h2>
            <?php if ($modules && $modules->num_rows > 0): ?>
                <table>
                    <tr><th>ID</th><th>Code</th><th>Intitulé</th><th>Crédits</th><th>Coef</th></tr>
                    <?php while($m = $modules->fetch_assoc()): ?>
                        <tr>
                            <td><?= (int)$m['id_module'] ?></td>
                            <td><?= h($m['code']) ?></td>
                            <td><?= h($m['intitule']) ?></td>
                            <td><?= (int)$m['credits'] ?></td>
                            <td><?= (int)$m['coefficient'] ?></td>
                        </tr>
                    <?php endwhile; ?>
                </table>
                <p class="muted">⚠ La suppression de la filière supprimera ces modules (ON DELETE CASCADE).</p>
            <?php else: ?>
                <p class="muted">Aucun module pour cette filière.</p>
            <?php endif; ?>
        </div>

    <?php elseif ($action === 'edit' && $editFiliere): ?>
        <div class="card">
            <div class="topbar">
                <h2>✏ Modifier filière</h2>
                <a class="btn btn-gray" href="filieres.php">⬅ Retour</a>
            </div>

            <p class="muted">Le code est en lecture seule (si tu veux le rendre modifiable, dis-moi).</p>

            <form method="post" action="filieres.php?action=edit&id=<?= (int)$editFiliere['id_filiere'] ?>">
                <input type="hidden" name="id" value="<?= (int)$editFiliere['id_filiere'] ?>">

                <div class="row">
                    <div>
                        <label>Code (lecture seule)</label>
                        <input value="<?= h($editFiliere['code']) ?>" disabled>
                    </div>
                    <div>
                        <label>Durée (ans) *</label>
                        <input type="number" min="1" name="duree" value="<?= (int)$editFiliere['duree'] ?>" required>
                    </div>
                </div>

                <label>Intitulé *</label>
                <input name="intitule" value="<?= h($editFiliere['intitule']) ?>" required>

                <div class="row">
                    <div>
                        <label>Niveau *</label>
                        <select name="niveau" required>
                            <?php
                                $opts = ["Licence","Master","Doctorat","Autre"];
                                foreach ($opts as $opt) {
                                    $sel = ($editFiliere['niveau'] === $opt) ? "selected" : "";
                                    echo "<option $sel>".h($opt)."</option>";
                                }
                            ?>
                        </select>
                    </div>
                    <div>
                        <label>Type *</label>
                        <select name="type" required>
                            <?php
                                $opts2 = ["Generale","Professionnelle","Autre"];
                                foreach ($opts2 as $opt) {
                                    $sel = ($editFiliere['type'] === $opt) ? "selected" : "";
                                    echo "<option $sel>".h($opt)."</option>";
                                }
                            ?>
                        </select>
                    </div>
                </div>

                <button type="submit" name="submit_edit">Enregistrer</button>
            </form>
        </div>

    <?php else: ?>
        <div class="grid">
            <div class="card">
                <h2>➕ Ajouter une filière</h2>
                <form method="post" action="filieres.php?action=add">
                    <div class="row">
                        <div><label>Code *</label><input name="code" required placeholder="Ex: INF-L3"></div>
                        <div><label>Durée (ans) *</label><input type="number" min="1" name="duree" required value="3"></div>
                    </div>

                    <label>Intitulé *</label>
                    <input name="intitule" required placeholder="Ex: Licence Informatique">

                    <div class="row">
                        <div>
                            <label>Niveau *</label>
                            <select name="niveau" required>
                                <option>Licence</option>
                                <option>Master</option>
                                <option>Doctorat</option>
                                <option>Autre</option>
                            </select>
                        </div>
                        <div>
                            <label>Type *</label>
                            <select name="type" required>
                                <option>Generale</option>
                                <option>Professionnelle</option>
                                <option>Autre</option>
                            </select>
                        </div>
                    </div>

                    <button type="submit" name="submit_add">Ajouter</button>
                    <p class="muted">L’unicité (Code) est vérifiée avant insertion.</p>
                </form>
            </div>

            <div class="card">
                <h2>🔍 Recherche & filtres</h2>
                <form method="get" action="filieres.php">
                    <label>Recherche (code, intitulé)</label>
                    <input name="q" value="<?= h($q) ?>" placeholder="Ex: INF, Licence...">

                    <div class="row">
                        <div>
                            <label>Niveau</label>
                            <select name="niveau">
                                <option value="">Tous</option>
                                <?php while($n = $niveaux->fetch_assoc()): ?>
                                    <option <?= $niveau===$n['niveau']?'selected':'' ?>>
                                        <?= h($n['niveau']) ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div>
                            <label>Type</label>
                            <select name="type">
                                <option value="">Tous</option>
                                <?php while($t = $types->fetch_assoc()): ?>
                                    <option <?= $type===$t['type']?'selected':'' ?>>
                                        <?= h($t['type']) ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                    </div>

                    <button type="submit">Appliquer</button>
                    <p class="muted">Filtres appliqués sur la table FILIERE.</p>
                </form>
            </div>
        </div>

        <div class="card" style="margin-top:16px;">
            <div class="topbar">
                <h2>📋 Liste des filières</h2>
                <div class="muted">Total: <b><?= (int)$total ?></b></div>
            </div>

            <table>
                <tr>
                    <th>ID</th><th>Code</th><th>Intitulé</th>
                    <th>Niveau</th><th>Durée</th><th>Type</th>
                    <th>Modules</th><th>Inscriptions</th><th>Actions</th>
                </tr>

                <?php while($f = $list->fetch_assoc()): ?>
                    <tr>
                        <td><?= (int)$f['id_filiere'] ?></td>
                        <td><?= h($f['code']) ?></td>
                        <td><?= h($f['intitule']) ?></td>
                        <td><?= h($f['niveau']) ?></td>
                        <td><?= (int)$f['duree'] ?></td>
                        <td><?= h($f['type']) ?></td>
                        <td><?= (int)$f['nb_modules'] ?></td>
                        <td><?= (int)$f['nb_inscriptions'] ?></td>
                        <td>
                            <a class="btn btn-dark" href="filieres.php?<?= h(buildQuery(['action'=>'view','id'=>$f['id_filiere']])) ?>">👁</a>
                            <a class="btn btn-gray" href="filieres.php?<?= h(buildQuery(['action'=>'edit','id'=>$f['id_filiere']])) ?>">✏</a>
                            <a class="btn btn-red"
                               href="filieres.php?<?= h(buildQuery(['action'=>'delete','id'=>$f['id_filiere']])) ?>"
                               onclick="return confirm('Supprimer cette filière ? (Modules supprimés via cascade, mais si inscriptions existent => suppression bloquée)');">🗑</a>
                        </td>
                    </tr>
                <?php endwhile; ?>
            </table>

            <div class="pagination">
                <span class="muted">Page <?= (int)$page ?> / <?= (int)$totalPages ?></span>
                <?php if ($page > 1): ?>
                    <a class="btn btn-gray" href="filieres.php?<?= h(buildQuery(['page'=>$page-1])) ?>">◀</a>
                <?php endif; ?>
                <?php if ($page < $totalPages): ?>
                    <a class="btn btn-gray" href="filieres.php?<?= h(buildQuery(['page'=>$page+1])) ?>">▶</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

</body>
</html>
