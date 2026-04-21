<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
include "db.php";

/* ===============================
   SUPPRESSION (CASCADE GÉRÉ PAR BD)
================================ */
if (isset($_GET['action']) && $_GET['action'] === 'delete') {
    $id = (int)$_GET['id'];
    $conn->query("DELETE FROM etudiant WHERE id_etudiant = $id");
    header("Location: etudiants.php");
    exit;
}

/* ===============================
   AJOUT + UNICITÉ
================================ */
$msg = "";
if (isset($_POST['add'])) {

    $check = $conn->query("
        SELECT 1 FROM etudiant
        WHERE matricule='{$_POST['matricule']}'
           OR cne='{$_POST['cne']}'
           OR cni='{$_POST['cni']}'
    ");

    if ($check->num_rows > 0) {
        $msg = "❌ Matricule, CNE ou CNI déjà existant";
    } else {
        $conn->query("
            INSERT INTO etudiant
            (matricule,cne,cni,nom,prenom,date_naissance,email,telephone,statut)
            VALUES (
                '{$_POST['matricule']}',
                '{$_POST['cne']}',
                '{$_POST['cni']}',
                '{$_POST['nom']}',
                '{$_POST['prenom']}',
                '{$_POST['date_naissance']}',
                '{$_POST['email']}',
                '{$_POST['telephone']}',
                'Actif'
            )
        ");
        header("Location: etudiants.php");
        exit;
    }
}

/* ===============================
   MODIFICATION (EMAIL / TEL / STATUT)
================================ */
if (isset($_POST['edit'])) {
    $id = (int)$_POST['id'];
    $conn->query("
        UPDATE etudiant SET
            email='{$_POST['email']}',
            telephone='{$_POST['telephone']}',
            statut='{$_POST['statut']}'
        WHERE id_etudiant=$id
    ");
    header("Location: etudiants.php");
    exit;
}

/* ===============================
   RECHERCHE & FILTRES
================================ */
$where = "1";
if (!empty($_GET['q'])) {
    $q = $_GET['q'];
    $where .= " AND (
        e.matricule LIKE '%$q%' OR
        e.cne LIKE '%$q%' OR
        e.cni LIKE '%$q%' OR
        e.nom LIKE '%$q%' OR
        e.prenom LIKE '%$q%'
    )";
}
if (!empty($_GET['statut'])) {
    $where .= " AND e.statut='{$_GET['statut']}'";
}
if (!empty($_GET['id_filiere'])) {
    $where .= " AND i.id_filiere={$_GET['id_filiere']}";
}
if (!empty($_GET['id_annee'])) {
    $where .= " AND i.id_annee={$_GET['id_annee']}";
}

$result = $conn->query("
SELECT DISTINCT e.*
FROM etudiant e
LEFT JOIN inscription i ON e.id_etudiant = i.id_etudiant
WHERE $where
ORDER BY e.id_etudiant DESC
");

/* Données filtres */
$filieres = $conn->query("SELECT * FROM filiere");
$annees   = $conn->query("SELECT * FROM annee_academique");
?>
<?php
// etudiants.php — CRUD + recherche + filtres + détails + export + pagination
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once "db.php";

// ------------------------------
// Helpers
// ------------------------------
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function redirect($url = "etudiants.php") {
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
$statut = trim($_GET['statut'] ?? "");
$id_filiere = isset($_GET['id_filiere']) && $_GET['id_filiere'] !== "" ? (int)$_GET['id_filiere'] : null;
$id_annee = isset($_GET['id_annee']) && $_GET['id_annee'] !== "" ? (int)$_GET['id_annee'] : null;

// Pagination
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

// ------------------------------
// EXPORT CSV (bonus)
// ------------------------------
if ($action === 'export') {
    // même filtres que list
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
    if ($statut !== "") { $where[] = "e.statut = ?"; $params[] = $statut; $types .= "s"; }
    if ($id_filiere !== null) { $where[] = "i.id_filiere = ?"; $params[] = $id_filiere; $types .= "i"; }
    if ($id_annee !== null) { $where[] = "i.id_annee = ?"; $params[] = $id_annee; $types .= "i"; }

    $whereSql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

    $sql = "
        SELECT DISTINCT
          e.id_etudiant, e.matricule, e.cne, e.cni, e.nom, e.prenom,
          e.date_naissance, e.email, e.telephone, e.statut
        FROM etudiant e
        LEFT JOIN inscription i ON i.id_etudiant = e.id_etudiant
        $whereSql
        ORDER BY e.id_etudiant DESC
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) { http_response_code(500); exit("Erreur SQL"); }
    if ($types !== "") $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="etudiants.csv"');

    $out = fopen('php://output', 'w');
    fputcsv($out, ["id_etudiant","matricule","cne","cni","nom","prenom","date_naissance","email","telephone","statut"]);

    while ($row = $res->fetch_assoc()) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

// ------------------------------
// AJOUT étudiant (POST)
// ------------------------------
if ($action === 'add' && isset($_POST['submit_add'])) {
    $matricule = trim($_POST['matricule'] ?? "");
    $cne = trim($_POST['cne'] ?? "");
    $cni = trim($_POST['cni'] ?? "");
    $nom = trim($_POST['nom'] ?? "");
    $prenom = trim($_POST['prenom'] ?? "");
    $date_naissance = trim($_POST['date_naissance'] ?? "");
    $email = trim($_POST['email'] ?? "");
    $telephone = trim($_POST['telephone'] ?? "");

    if ($matricule==="" || $cne==="" || $cni==="" || $nom==="" || $prenom==="" || $date_naissance==="") {
        $err = "❌ Champs obligatoires manquants.";
    } else {
        // Vérifier unicité (matricule/cne/cni)
        $check = $conn->prepare("SELECT id_etudiant, matricule, cne, cni FROM etudiant WHERE matricule=? OR cne=? OR cni=?");
        $check->bind_param("sss", $matricule, $cne, $cni);
        $check->execute();
        $dup = $check->get_result()->fetch_assoc();

        if ($dup) {
            // message précis
            $conflict = [];
            if ($dup['matricule'] === $matricule) $conflict[] = "matricule";
            if ($dup['cne'] === $cne) $conflict[] = "CNE";
            if ($dup['cni'] === $cni) $conflict[] = "CNI";
            $err = "❌ Unicité violée : " . implode(", ", $conflict) . " déjà existant(s).";
        } else {
            $statut_init = "Actif";
            $stmt = $conn->prepare("
                INSERT INTO etudiant (matricule, cne, cni, nom, prenom, date_naissance, email, telephone, statut)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("sssssssss", $matricule, $cne, $cni, $nom, $prenom, $date_naissance, $email, $telephone, $statut_init);
            if ($stmt->execute()) {
                redirect("etudiants.php?msg=add_ok");
            } else {
                $err = "❌ Erreur d'ajout : " . h($conn->error);
            }
        }
    }
}

// ------------------------------
// MODIFIER étudiant (POST)
// Interdit: CNE/CNI/matricule
// Autorisé: email/téléphone/statut
// ------------------------------
if ($action === 'edit' && isset($_POST['submit_edit'])) {
    $id_post = (int)($_POST['id'] ?? 0);
    $email = trim($_POST['email'] ?? "");
    $telephone = trim($_POST['telephone'] ?? "");
    $statut_new = trim($_POST['statut'] ?? "");

    if (!in_array($statut_new, ["Actif","Suspendu"], true)) {
        $err = "❌ Statut invalide.";
    } else {
        $stmt = $conn->prepare("UPDATE etudiant SET email=?, telephone=?, statut=? WHERE id_etudiant=?");
        $stmt->bind_param("sssi", $email, $telephone, $statut_new, $id_post);
        if ($stmt->execute()) {
            redirect("etudiants.php?msg=edit_ok");
        } else {
            $err = "❌ Erreur de modification : " . h($conn->error);
        }
    }
}

// ------------------------------
// SUPPRIMER étudiant (GET)
// La cascade sur inscription doit être ON DELETE CASCADE
// ------------------------------
if ($action === 'delete' && $id > 0) {
    $stmt = $conn->prepare("DELETE FROM etudiant WHERE id_etudiant=?");
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) {
        redirect("etudiants.php?msg=del_ok");
    } else {
        $err = "❌ Erreur de suppression : " . h($conn->error);
    }
}

// ------------------------------
// Messages rapides
// ------------------------------
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'add_ok') $msg = "✅ Étudiant ajouté avec succès.";
    if ($_GET['msg'] === 'edit_ok') $msg = "✅ Étudiant modifié avec succès.";
    if ($_GET['msg'] === 'del_ok') $msg = "✅ Étudiant supprimé (inscriptions supprimées via cascade).";
}

// ------------------------------
// Données pour filtres (filière / année)
// ------------------------------
$filieres = $conn->query("SELECT id_filiere, code, intitule FROM filiere ORDER BY intitule");
$annees = $conn->query("SELECT id_annee, libelle FROM annee_academique ORDER BY date_debut DESC");

// ------------------------------
// VIEW: Détails étudiant + inscriptions
// ------------------------------
$student = null;
$inscriptions = null;
if ($action === 'view' && $id > 0) {
    $stmt = $conn->prepare("SELECT * FROM etudiant WHERE id_etudiant=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $student = $stmt->get_result()->fetch_assoc();

    $stmt2 = $conn->prepare("
        SELECT i.id_inscription, i.date_inscription, i.statut_inscription,
               f.code AS fil_code, f.intitule AS fil_intitule,
               a.libelle AS annee_libelle
        FROM inscription i
        JOIN filiere f ON f.id_filiere = i.id_filiere
        JOIN annee_academique a ON a.id_annee = i.id_annee
        WHERE i.id_etudiant = ?
        ORDER BY i.date_inscription DESC
    ");
    $stmt2->bind_param("i", $id);
    $stmt2->execute();
    $inscriptions = $stmt2->get_result();
}

// ------------------------------
// VIEW: Edit load student
// ------------------------------
$editStudent = null;
if ($action === 'edit' && $id > 0 && !isset($_POST['submit_edit'])) {
    $stmt = $conn->prepare("SELECT * FROM etudiant WHERE id_etudiant=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $editStudent = $stmt->get_result()->fetch_assoc();
}

// ------------------------------
// LIST: récupérer liste + total (avec filtres filière/année via inscription)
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
if ($statut !== "") { $where[] = "e.statut = ?"; $params[] = $statut; $types .= "s"; }
if ($id_filiere !== null) { $where[] = "i.id_filiere = ?"; $params[] = $id_filiere; $types .= "i"; }
if ($id_annee !== null) { $where[] = "i.id_annee = ?"; $params[] = $id_annee; $types .= "i"; }

$whereSql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

// Total
$sqlCount = "
    SELECT COUNT(DISTINCT e.id_etudiant) AS total
    FROM etudiant e
    LEFT JOIN inscription i ON i.id_etudiant = e.id_etudiant
    $whereSql
";
$stmtC = $conn->prepare($sqlCount);
if ($types !== "") $stmtC->bind_param($types, ...$params);
$stmtC->execute();
$total = (int)($stmtC->get_result()->fetch_assoc()['total'] ?? 0);
$totalPages = max(1, (int)ceil($total / $perPage));

// Liste (on affiche aussi filière+année “actuelle” si disponible)
// Ici on prend la dernière inscription (par date) pour afficher un résumé.
$sqlList = "
    SELECT
      e.*,
      f.intitule AS filiere,
      a.libelle AS annee
    FROM etudiant e
    LEFT JOIN inscription i ON i.id_inscription = (
        SELECT i2.id_inscription
        FROM inscription i2
        WHERE i2.id_etudiant = e.id_etudiant
        ORDER BY i2.date_inscription DESC
        LIMIT 1
    )
    LEFT JOIN filiere f ON f.id_filiere = i.id_filiere
    LEFT JOIN annee_academique a ON a.id_annee = i.id_annee
    $whereSql
    ORDER BY e.id_etudiant DESC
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
<title>Gestion des étudiants</title>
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
    <a href="etudiants.php">🎓 Étudiants</a>
    <a class="btn btn-gray" href="etudiants.php?<?= h(buildQuery(['action'=>'export'])) ?>">⬇ Export CSV</a>
</div>

<div class="wrap">
    <h1>Gestion des étudiants</h1>

    <?php if ($msg): ?><div class="msg ok"><?= h($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="msg bad"><?= h($err) ?></div><?php endif; ?>

    <?php if ($action === 'view' && $student): ?>
        <div class="card">
            <div class="topbar">
                <h2>📌 Détails étudiant</h2>
                <div>
                    <a class="btn btn-dark" href="etudiants.php?<?= h(buildQuery(['action'=>'edit','id'=>$student['id_etudiant']])) ?>">✏ Modifier</a>
                    <a class="btn btn-gray" href="etudiants.php">⬅ Retour</a>
                </div>
            </div>

            <p><b>Matricule:</b> <?= h($student['matricule']) ?> | <b>CNE:</b> <?= h($student['cne']) ?> | <b>CNI:</b> <?= h($student['cni']) ?></p>
            <p><b>Nom:</b> <?= h($student['nom']) ?> <?= h($student['prenom']) ?> | <b>Date naissance:</b> <?= h($student['date_naissance']) ?></p>
            <p><b>Email:</b> <?= h($student['email']) ?> | <b>Tél:</b> <?= h($student['telephone']) ?> |
                <b>Statut:</b>
                <?php if ($student['statut']==='Actif'): ?>
                    <span class="badge b-actif">Actif</span>
                <?php else: ?>
                    <span class="badge b-susp">Suspendu</span>
                <?php endif; ?>
            </p>

            <h2>📝 Inscriptions associées</h2>
            <?php if ($inscriptions && $inscriptions->num_rows > 0): ?>
                <table>
                    <tr><th>ID</th><th>Date</th><th>Filière</th><th>Année</th><th>Statut</th></tr>
                    <?php while($i = $inscriptions->fetch_assoc()): ?>
                        <tr>
                            <td><?= h($i['id_inscription']) ?></td>
                            <td><?= h($i['date_inscription']) ?></td>
                            <td><?= h($i['fil_intitule']) ?> (<?= h($i['fil_code']) ?>)</td>
                            <td><?= h($i['annee_libelle']) ?></td>
                            <td><?= h($i['statut_inscription']) ?></td>
                        </tr>
                    <?php endwhile; ?>
                </table>
                <p class="muted">⚠ La suppression d’un étudiant supprimera ces inscriptions automatiquement (ON DELETE CASCADE).</p>
            <?php else: ?>
                <p class="muted">Aucune inscription pour cet étudiant.</p>
            <?php endif; ?>
        </div>

    <?php elseif ($action === 'edit' && $editStudent): ?>
        <div class="card">
            <div class="topbar">
                <h2>✏ Modifier étudiant (email / téléphone / statut)</h2>
                <a class="btn btn-gray" href="etudiants.php">⬅ Retour</a>
            </div>

            <p class="muted">CNE / CNI / Matricule ne sont pas modifiables (règle du projet).</p>

            <form method="post" action="etudiants.php?action=edit&id=<?= (int)$editStudent['id_etudiant'] ?>">
                <input type="hidden" name="id" value="<?= (int)$editStudent['id_etudiant'] ?>">

                <div class="row">
                    <div>
                        <label>Matricule (lecture seule)</label>
                        <input value="<?= h($editStudent['matricule']) ?>" disabled>
                    </div>
                    <div>
                        <label>CNE (lecture seule)</label>
                        <input value="<?= h($editStudent['cne']) ?>" disabled>
                    </div>
                </div>

                <div class="row">
                    <div>
                        <label>Email</label>
                        <input name="email" value="<?= h($editStudent['email']) ?>">
                    </div>
                    <div>
                        <label>Téléphone</label>
                        <input name="telephone" value="<?= h($editStudent['telephone']) ?>">
                    </div>
                </div>

                <label>Statut</label>
                <select name="statut">
                    <option <?= $editStudent['statut']==='Actif'?'selected':'' ?>>Actif</option>
                    <option <?= $editStudent['statut']==='Suspendu'?'selected':'' ?>>Suspendu</option>
                </select>

                <button type="submit" name="submit_edit">Enregistrer</button>
            </form>
        </div>

    <?php else: ?>
        <div class="grid">
            <div class="card">
                <h2>➕ Ajouter un étudiant</h2>
                <form method="post" action="etudiants.php?action=add">
                    <div class="row">
                        <div><label>Matricule *</label><input name="matricule" required></div>
                        <div><label>Date de naissance *</label><input type="date" name="date_naissance" required></div>
                    </div>

                    <div class="row">
                        <div><label>CNE *</label><input name="cne" required></div>
                        <div><label>CNI *</label><input name="cni" required></div>
                    </div>

                    <div class="row">
                        <div><label>Nom *</label><input name="nom" required></div>
                        <div><label>Prénom *</label><input name="prenom" required></div>
                    </div>

                    <div class="row">
                        <div><label>Email</label><input name="email"></div>
                        <div><label>Téléphone</label><input name="telephone"></div>
                    </div>

                    <button type="submit" name="submit_add">Ajouter</button>
                    <p class="muted">L’unicité (Matricule/CNE/CNI) est vérifiée avant insertion.</p>
                </form>
            </div>

            <div class="card">
                <h2>🔍 Recherche & filtres</h2>
                <form method="get" action="etudiants.php">
                    <label>Recherche (matricule, CNE, CNI, nom, prénom)</label>
                    <input name="q" value="<?= h($q) ?>" placeholder="Ex: 2024A001, AB123..., Ali...">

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

                    <label>Année académique</label>
                    <select name="id_annee">
                        <option value="">Toutes</option>
                        <?php while($a = $annees->fetch_assoc()): ?>
                            <option value="<?= (int)$a['id_annee'] ?>" <?= ($id_annee===(int)$a['id_annee'])?'selected':'' ?>>
                                <?= h($a['libelle']) ?>
                            </option>
                        <?php endwhile; ?>
                    </select>

                    <button type="submit">Appliquer</button>
                    <p class="muted">Filtres filière/année utilisent INSCRIPTION (JOIN).</p>
                </form>
            </div>
        </div>

        <div class="card" style="margin-top:16px;">
            <div class="topbar">
                <h2>📋 Liste des étudiants</h2>
                <div class="muted">Total: <b><?= (int)$total ?></b></div>
            </div>

            <table>
                <tr>
                    <th>ID</th><th>Matricule</th><th>Nom</th><th>Prénom</th>
                    <th>Statut</th><th>Filière</th><th>Année</th><th>Actions</th>
                </tr>

                <?php while($e = $list->fetch_assoc()): ?>
                    <tr>
                        <td><?= (int)$e['id_etudiant'] ?></td>
                        <td><?= h($e['matricule']) ?></td>
                        <td><?= h($e['nom']) ?></td>
                        <td><?= h($e['prenom']) ?></td>
                        <td>
                            <?php if ($e['statut']==='Actif'): ?>
                                <span class="badge b-actif">Actif</span>
                            <?php else: ?>
                                <span class="badge b-susp">Suspendu</span>
                            <?php endif; ?>
                        </td>
                        <td><?= h($e['filiere'] ?? '-') ?></td>
                        <td><?= h($e['annee'] ?? '-') ?></td>
                        <td>
                            <a class="btn btn-dark" href="etudiants.php?<?= h(buildQuery(['action'=>'view','id'=>$e['id_etudiant']])) ?>">👁</a>
                            <a class="btn btn-gray" href="etudiants.php?<?= h(buildQuery(['action'=>'edit','id'=>$e['id_etudiant']])) ?>">✏</a>
                            <a class="btn btn-red"
                               href="etudiants.php?<?= h(buildQuery(['action'=>'delete','id'=>$e['id_etudiant']])) ?>"
                               onclick="return confirm('Supprimer cet étudiant ? (Inscriptions supprimées via cascade)');">🗑</a>
                        </td>
                    </tr>
                <?php endwhile; ?>
            </table>

            <div class="pagination">
                <span class="muted">Page <?= (int)$page ?> / <?= (int)$totalPages ?></span>
                <?php if ($page > 1): ?>
                    <a class="btn btn-gray" href="etudiants.php?<?= h(buildQuery(['page'=>$page-1])) ?>">◀</a>
                <?php endif; ?>
                <?php if ($page < $totalPages): ?>
                    <a class="btn btn-gray" href="etudiants.php?<?= h(buildQuery(['page'=>$page+1])) ?>">▶</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

</body>
</html>
