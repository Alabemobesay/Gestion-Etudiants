<?php
// annee_academique.php — CRUD + recherche + filtres + détails + export + pagination
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once "db.php";

// ------------------------------
// Helpers
// ------------------------------
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function redirect($url = "annee_academique.php") {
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
$statut = trim($_GET['statut'] ?? ""); // Ouverte / Cloturee / etc.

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
        $where[] = "(a.libelle LIKE CONCAT('%', ?, '%'))";
        $params[] = $q; $types .= "s";
    }
    if ($statut !== "") {
        $where[] = "a.statut = ?";
        $params[] = $statut; $types .= "s";
    }
    $whereSql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

    $sql = "
        SELECT a.id_annee, a.libelle, a.date_debut, a.date_fin, a.statut
        FROM annee_academique a
        $whereSql
        ORDER BY a.date_debut DESC, a.id_annee DESC
    ";
    $stmt = $conn->prepare($sql);
    if (!$stmt) { http_response_code(500); exit("Erreur SQL"); }
    if ($types !== "") $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="annees_academiques.csv"');

    $out = fopen('php://output', 'w');
    fputcsv($out, ["id_annee","libelle","date_debut","date_fin","statut"]);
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
    $libelle = trim($_POST['libelle'] ?? "");
    $date_debut = trim($_POST['date_debut'] ?? "");
    $date_fin = trim($_POST['date_fin'] ?? "");
    $statut_new = trim($_POST['statut'] ?? "Ouverte");

    $allowed_statuts = ["Ouverte", "Cloturee"];

    if ($libelle === "" || $date_debut === "" || $date_fin === "" || $statut_new === "") {
        $err = "❌ Champs obligatoires manquants.";
    } elseif (!in_array($statut_new, $allowed_statuts, true)) {
        $err = "❌ Statut invalide.";
    } elseif ($date_debut > $date_fin) {
        $err = "❌ La date de début doit être <= date de fin.";
    } else {
        // Unicité libellé
        $check = $conn->prepare("SELECT id_annee FROM annee_academique WHERE libelle=?");
        $check->bind_param("s", $libelle);
        $check->execute();
        $dup = $check->get_result()->fetch_assoc();

        if ($dup) {
            $err = "❌ Unicité violée : libellé déjà existant.";
        } else {
            // Optionnel: si Ouverte => fermer les autres ouvertes (règle pratique)
            if ($statut_new === "Ouverte") {
                $conn->query("UPDATE annee_academique SET statut='Cloturee' WHERE statut='Ouverte'");
            }

            $stmt = $conn->prepare("
                INSERT INTO annee_academique (libelle, date_debut, date_fin, statut)
                VALUES (?, ?, ?, ?)
            ");
            $stmt->bind_param("ssss", $libelle, $date_debut, $date_fin, $statut_new);

            if ($stmt->execute()) {
                redirect("annee_academique.php?msg=add_ok");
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

    $libelle = trim($_POST['libelle'] ?? "");
    $date_debut = trim($_POST['date_debut'] ?? "");
    $date_fin = trim($_POST['date_fin'] ?? "");
    $statut_new = trim($_POST['statut'] ?? "");

    $allowed_statuts = ["Ouverte", "Cloturee"];

    if ($id_post <= 0) {
        $err = "❌ Identifiant invalide.";
    } elseif ($libelle === "" || $date_debut === "" || $date_fin === "" || $statut_new === "") {
        $err = "❌ Champs obligatoires manquants.";
    } elseif (!in_array($statut_new, $allowed_statuts, true)) {
        $err = "❌ Statut invalide.";
    } elseif ($date_debut > $date_fin) {
        $err = "❌ La date de début doit être <= date de fin.";
    } else {
        // Unicité libellé (sauf lui-même)
        $check = $conn->prepare("SELECT id_annee FROM annee_academique WHERE libelle=? AND id_annee<>?");
        $check->bind_param("si", $libelle, $id_post);
        $check->execute();
        $dup = $check->get_result()->fetch_assoc();

        if ($dup) {
            $err = "❌ Unicité violée : libellé déjà existant.";
        } else {
            // si Ouverte => fermer les autres ouvertes
            if ($statut_new === "Ouverte") {
                $stmtClose = $conn->prepare("UPDATE annee_academique SET statut='Cloturee' WHERE statut='Ouverte' AND id_annee<>?");
                $stmtClose->bind_param("i", $id_post);
                $stmtClose->execute();
            }

            $stmt = $conn->prepare("
                UPDATE annee_academique
                SET libelle=?, date_debut=?, date_fin=?, statut=?
                WHERE id_annee=?
            ");
            $stmt->bind_param("ssssi", $libelle, $date_debut, $date_fin, $statut_new, $id_post);

            if ($stmt->execute()) {
                redirect("annee_academique.php?msg=edit_ok");
            } else {
                $err = "❌ Erreur de modification : " . h($conn->error);
            }
        }
    }
}

// ------------------------------
// SUPPRIMER (GET)
// - semestres: CASCADE ok
// - inscriptions: FK sans cascade => suppression impossible si inscriptions existent
// ------------------------------
if ($action === 'delete' && $id > 0) {
    // Vérifier si inscriptions existent
    $chk = $conn->prepare("SELECT COUNT(*) AS c FROM inscription WHERE id_annee=?");
    $chk->bind_param("i", $id);
    $chk->execute();
    $c = (int)($chk->get_result()->fetch_assoc()['c'] ?? 0);

    if ($c > 0) {
        $err = "❌ Suppression impossible : cette année a $c inscription(s). Supprime d’abord les inscriptions associées.";
    } else {
        $stmt = $conn->prepare("DELETE FROM annee_academique WHERE id_annee=?");
        $stmt->bind_param("i", $id);
        if ($stmt->execute()) {
            redirect("annee_academique.php?msg=del_ok");
        } else {
            $err = "❌ Erreur de suppression : " . h($conn->error);
        }
    }
}

// ------------------------------
// Messages rapides
// ------------------------------
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'add_ok') $msg = "✅ Année académique ajoutée avec succès.";
    if ($_GET['msg'] === 'edit_ok') $msg = "✅ Année académique modifiée avec succès.";
    if ($_GET['msg'] === 'del_ok') $msg = "✅ Année académique supprimée (semestres supprimés via cascade).";
}

// ------------------------------
// VIEW: Détails année + semestres + statistiques
// ------------------------------
$annee = null;
$semestres = null;
$stats = ['inscriptions'=>0,'semestres'=>0];

if ($action === 'view' && $id > 0) {
    $stmt = $conn->prepare("SELECT * FROM annee_academique WHERE id_annee=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $annee = $stmt->get_result()->fetch_assoc();

    $stmtS = $conn->prepare("
        SELECT id_semestre, code, ordre, date_debut, date_fin
        FROM semestre
        WHERE id_annee=?
        ORDER BY ordre ASC, date_debut ASC
    ");
    $stmtS->bind_param("i", $id);
    $stmtS->execute();
    $semestres = $stmtS->get_result();

    $stmtI = $conn->prepare("SELECT COUNT(*) AS c FROM inscription WHERE id_annee=?");
    $stmtI->bind_param("i", $id);
    $stmtI->execute();
    $stats['inscriptions'] = (int)($stmtI->get_result()->fetch_assoc()['c'] ?? 0);

    $stmtSC = $conn->prepare("SELECT COUNT(*) AS c FROM semestre WHERE id_annee=?");
    $stmtSC->bind_param("i", $id);
    $stmtSC->execute();
    $stats['semestres'] = (int)($stmtSC->get_result()->fetch_assoc()['c'] ?? 0);
}

// ------------------------------
// VIEW: Edit load
// ------------------------------
$editAnnee = null;
if ($action === 'edit' && $id > 0 && !isset($_POST['submit_edit'])) {
    $stmt = $conn->prepare("SELECT * FROM annee_academique WHERE id_annee=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $editAnnee = $stmt->get_result()->fetch_assoc();
}

// ------------------------------
// LIST: récupérer liste + total (avec filtres)
// ------------------------------
$where = [];
$params = [];
$types = "";

if ($q !== "") {
    $where[] = "(a.libelle LIKE CONCAT('%', ?, '%'))";
    $params[] = $q; $types .= "s";
}
if ($statut !== "") {
    $where[] = "a.statut = ?";
    $params[] = $statut; $types .= "s";
}
$whereSql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

// Total
$sqlCount = "
    SELECT COUNT(*) AS total
    FROM annee_academique a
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
      a.*,
      (SELECT COUNT(*) FROM semestre s WHERE s.id_annee=a.id_annee) AS nb_semestres,
      (SELECT COUNT(*) FROM inscription i WHERE i.id_annee=a.id_annee) AS nb_inscriptions
    FROM annee_academique a
    $whereSql
    ORDER BY a.date_debut DESC, a.id_annee DESC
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
<title>Gestion des années académiques</title>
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
    .b-open{background:#e8fff2;color:#0f7a3a}
    .b-closed{background:#fff3e6;color:#9a4d00}
    .muted{color:#6b7280;font-size:13px}
</style>
</head>
<body>

<div class="nav">
    <a href="index.php">🏠 Accueil</a>
    <a href="annee_academique.php">📅 Années académiques</a>
    <a class="btn btn-gray" href="annee_academique.php?<?= h(buildQuery(['action'=>'export'])) ?>">⬇ Export CSV</a>
</div>

<div class="wrap">
    <h1>Gestion des années académiques</h1>

    <?php if ($msg): ?><div class="msg ok"><?= h($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="msg bad"><?= h($err) ?></div><?php endif; ?>

    <?php if ($action === 'view' && $annee): ?>
        <div class="card">
            <div class="topbar">
                <h2>📌 Détails année académique</h2>
                <div>
                    <a class="btn btn-dark" href="annee_academique.php?<?= h(buildQuery(['action'=>'edit','id'=>$annee['id_annee']])) ?>">✏ Modifier</a>
                    <a class="btn btn-gray" href="annee_academique.php">⬅ Retour</a>
                </div>
            </div>

            <p><b>Libellé:</b> <?= h($annee['libelle']) ?></p>
            <p><b>Période:</b> <?= h($annee['date_debut']) ?> ➜ <?= h($annee['date_fin']) ?></p>
            <p><b>Statut:</b>
                <?php if ($annee['statut']==='Ouverte'): ?>
                    <span class="badge b-open">Ouverte</span>
                <?php else: ?>
                    <span class="badge b-closed">Cloturée</span>
                <?php endif; ?>
            </p>

            <p class="muted">
                📌 Statistiques : <b><?= (int)$stats['semestres'] ?></b> semestre(s),
                <b><?= (int)$stats['inscriptions'] ?></b> inscription(s).
            </p>

            <h2>🗓 Semestres associés</h2>
            <?php if ($semestres && $semestres->num_rows > 0): ?>
                <table>
                    <tr><th>ID</th><th>Code</th><th>Ordre</th><th>Date début</th><th>Date fin</th></tr>
                    <?php while($s = $semestres->fetch_assoc()): ?>
                        <tr>
                            <td><?= (int)$s['id_semestre'] ?></td>
                            <td><?= h($s['code']) ?></td>
                            <td><?= (int)$s['ordre'] ?></td>
                            <td><?= h($s['date_debut']) ?></td>
                            <td><?= h($s['date_fin']) ?></td>
                        </tr>
                    <?php endwhile; ?>
                </table>
                <p class="muted">⚠ La suppression d’une année supprimera ces semestres automatiquement (ON DELETE CASCADE).</p>
            <?php else: ?>
                <p class="muted">Aucun semestre pour cette année.</p>
            <?php endif; ?>

            <?php if ((int)$stats['inscriptions'] > 0): ?>
                <p class="muted">ℹ Cette année contient des inscriptions : elle ne pourra pas être supprimée tant qu’elles existent.</p>
            <?php endif; ?>
        </div>

    <?php elseif ($action === 'edit' && $editAnnee): ?>
        <div class="card">
            <div class="topbar">
                <h2>✏ Modifier année académique</h2>
                <a class="btn btn-gray" href="annee_academique.php">⬅ Retour</a>
            </div>

            <form method="post" action="annee_academique.php?action=edit&id=<?= (int)$editAnnee['id_annee'] ?>">
                <input type="hidden" name="id" value="<?= (int)$editAnnee['id_annee'] ?>">

                <div class="row">
                    <div>
                        <label>Libellé *</label>
                        <input name="libelle" value="<?= h($editAnnee['libelle']) ?>" required>
                    </div>
                    <div>
                        <label>Statut *</label>
                        <select name="statut" required>
                            <option <?= $editAnnee['statut']==='Ouverte'?'selected':'' ?>>Ouverte</option>
                            <option <?= $editAnnee['statut']==='Cloturee'?'selected':'' ?>>Cloturee</option>
                        </select>
                    </div>
                </div>

                <div class="row">
                    <div>
                        <label>Date début *</label>
                        <input type="date" name="date_debut" value="<?= h($editAnnee['date_debut']) ?>" required>
                    </div>
                    <div>
                        <label>Date fin *</label>
                        <input type="date" name="date_fin" value="<?= h($editAnnee['date_fin']) ?>" required>
                    </div>
                </div>

                <button type="submit" name="submit_edit">Enregistrer</button>
                <p class="muted">Astuce : si tu mets “Ouverte”, les autres années “Ouverte” seront automatiquement passées à “Cloturee”.</p>
            </form>
        </div>

    <?php else: ?>
        <div class="grid">
            <div class="card">
                <h2>➕ Ajouter une année académique</h2>
                <form method="post" action="annee_academique.php?action=add">
                    <div class="row">
                        <div>
                            <label>Libellé * (ex: 2025-2026)</label>
                            <input name="libelle" required>
                        </div>
                        <div>
                            <label>Statut *</label>
                            <select name="statut" required>
                                <option>Ouverte</option>
                                <option>Cloturee</option>
                            </select>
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

                    <button type="submit" name="submit_add">Ajouter</button>
                    <p class="muted">L’unicité (libellé) est vérifiée avant insertion.</p>
                </form>
            </div>

            <div class="card">
                <h2>🔍 Recherche & filtres</h2>
                <form method="get" action="annee_academique.php">
                    <label>Recherche (libellé)</label>
                    <input name="q" value="<?= h($q) ?>" placeholder="Ex: 2024-2025">

                    <label>Statut</label>
                    <select name="statut">
                        <option value="">Tous</option>
                        <option <?= $statut==='Ouverte'?'selected':'' ?>>Ouverte</option>
                        <option <?= $statut==='Cloturee'?'selected':'' ?>>Cloturee</option>
                    </select>

                    <button type="submit">Appliquer</button>
                    <p class="muted">Recherche par libellé + filtre par statut.</p>
                </form>
            </div>
        </div>

        <div class="card" style="margin-top:16px;">
            <div class="topbar">
                <h2>📋 Liste des années académiques</h2>
                <div class="muted">Total: <b><?= (int)$total ?></b></div>
            </div>

            <table>
                <tr>
                    <th>ID</th><th>Libellé</th><th>Date début</th><th>Date fin</th>
                    <th>Statut</th><th>Semestres</th><th>Inscriptions</th><th>Actions</th>
                </tr>

                <?php while($a = $list->fetch_assoc()): ?>
                    <tr>
                        <td><?= (int)$a['id_annee'] ?></td>
                        <td><?= h($a['libelle']) ?></td>
                        <td><?= h($a['date_debut']) ?></td>
                        <td><?= h($a['date_fin']) ?></td>
                        <td>
                            <?php if ($a['statut']==='Ouverte'): ?>
                                <span class="badge b-open">Ouverte</span>
                            <?php else: ?>
                                <span class="badge b-closed">Cloturée</span>
                            <?php endif; ?>
                        </td>
                        <td><?= (int)$a['nb_semestres'] ?></td>
                        <td><?= (int)$a['nb_inscriptions'] ?></td>
                        <td>
                            <a class="btn btn-dark" href="annee_academique.php?<?= h(buildQuery(['action'=>'view','id'=>$a['id_annee']])) ?>">👁</a>
                            <a class="btn btn-gray" href="annee_academique.php?<?= h(buildQuery(['action'=>'edit','id'=>$a['id_annee']])) ?>">✏</a>
                            <a class="btn btn-red"
                               href="annee_academique.php?<?= h(buildQuery(['action'=>'delete','id'=>$a['id_annee']])) ?>"
                               onclick="return confirm('Supprimer cette année ? (Semestres supprimés via cascade. Inscriptions bloquent la suppression.)');">🗑</a>
                        </td>
                    </tr>
                <?php endwhile; ?>
            </table>

            <div class="pagination">
                <span class="muted">Page <?= (int)$page ?> / <?= (int)$totalPages ?></span>
                <?php if ($page > 1): ?>
                    <a class="btn btn-gray" href="annee_academique.php?<?= h(buildQuery(['page'=>$page-1])) ?>">◀</a>
                <?php endif; ?>
                <?php if ($page < $totalPages): ?>
                    <a class="btn btn-gray" href="annee_academique.php?<?= h(buildQuery(['page'=>$page+1])) ?>">▶</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

</body>
</html>
