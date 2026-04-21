<?php
// resultats.php — CRUD + recherche + filtres + détails + export + pagination (même structure que etudiants.php)
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once "db.php";

// ------------------------------
// Helpers
// ------------------------------
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function redirect($url = "resultats.php") {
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
$q = trim($_GET['q'] ?? "");               // matricule / cne / nom / prenom
$decision = trim($_GET['decision'] ?? ""); // Admis / Ajourné / Rattrapage...
$id_filiere = isset($_GET['id_filiere']) && $_GET['id_filiere'] !== "" ? (int)$_GET['id_filiere'] : null;
$id_annee   = isset($_GET['id_annee']) && $_GET['id_annee'] !== "" ? (int)$_GET['id_annee'] : null;
$id_semestre= isset($_GET['id_semestre']) && $_GET['id_semestre'] !== "" ? (int)$_GET['id_semestre'] : null;

// Pagination
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

// Listes autorisées (tu peux adapter si ton cahier de charge impose autre chose)
$DECISIONS = ["Admis", "Ajourné", "Rattrapage"];
$MENTIONS  = ["Passable","Assez bien","Bien","Très bien","Excellent"];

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
                 OR e.nom LIKE CONCAT('%', ?, '%')
                 OR e.prenom LIKE CONCAT('%', ?, '%'))";
        $params = array_merge($params, [$q,$q,$q,$q]);
        $types .= "ssss";
    }
    if ($decision !== "") { $where[] = "r.decision = ?"; $params[] = $decision; $types .= "s"; }
    if ($id_filiere !== null) { $where[] = "i.id_filiere = ?"; $params[] = $id_filiere; $types .= "i"; }
    if ($id_annee !== null) { $where[] = "i.id_annee = ?"; $params[] = $id_annee; $types .= "i"; }
    if ($id_semestre !== null) { $where[] = "r.id_semestre = ?"; $params[] = $id_semestre; $types .= "i"; }

    $whereSql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

    $sql = "
        SELECT
          r.id_resultat,
          r.decision,
          r.mention,
          r.id_inscription,
          r.id_semestre,
          e.matricule,
          e.cne,
          CONCAT(e.nom,' ',e.prenom) AS etudiant,
          f.intitule AS filiere,
          a.libelle  AS annee,
          CONCAT(s.code,' (ordre ',s.ordre,')') AS semestre
        FROM resultat r
        JOIN inscription i ON i.id_inscription = r.id_inscription
        JOIN etudiant e ON e.id_etudiant = i.id_etudiant
        JOIN filiere f ON f.id_filiere = i.id_filiere
        JOIN annee_academique a ON a.id_annee = i.id_annee
        JOIN semestre s ON s.id_semestre = r.id_semestre
        $whereSql
        ORDER BY r.id_resultat DESC
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) { http_response_code(500); exit("Erreur SQL"); }
    if ($types !== "") $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="resultats.csv"');

    $out = fopen('php://output', 'w');
    fputcsv($out, ["id_resultat","decision","mention","id_inscription","id_semestre","matricule","cne","etudiant","filiere","annee","semestre"]);
    while ($row = $res->fetch_assoc()) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

// ------------------------------
// AJOUT résultat (POST)
// ------------------------------
if ($action === 'add' && isset($_POST['submit_add'])) {
    $id_inscription = (int)($_POST['id_inscription'] ?? 0);
    $id_semestre = (int)($_POST['id_semestre'] ?? 0);
    $decision_new = trim($_POST['decision'] ?? "");
    $mention_new  = trim($_POST['mention'] ?? "");

    if ($id_inscription <= 0 || $id_semestre <= 0 || $decision_new === "") {
        $err = "❌ Champs obligatoires manquants.";
    } elseif (!in_array($decision_new, $DECISIONS, true)) {
        $err = "❌ Décision invalide.";
    } else {
        // mention facultative; si décision != Admis, on vide mention
        if ($decision_new !== "Admis") $mention_new = "";
        if ($mention_new !== "" && !in_array($mention_new, $MENTIONS, true)) {
            $err = "❌ Mention invalide.";
        } else {
            // Éviter doublon (même inscription + même semestre) — pratique même si pas contrainte SQL
            $check = $conn->prepare("SELECT id_resultat FROM resultat WHERE id_inscription=? AND id_semestre=?");
            $check->bind_param("ii", $id_inscription, $id_semestre);
            $check->execute();
            $dup = $check->get_result()->fetch_assoc();

            if ($dup) {
                $err = "❌ Résultat déjà existant pour cette inscription et ce semestre.";
            } else {
                $stmt = $conn->prepare("INSERT INTO resultat (decision, mention, id_inscription, id_semestre) VALUES (?, ?, ?, ?)");
                $stmt->bind_param("ssii", $decision_new, $mention_new, $id_inscription, $id_semestre);

                if ($stmt->execute()) {
                    redirect("resultats.php?msg=add_ok");
                } else {
                    $err = "❌ Erreur d'ajout : " . h($conn->error);
                }
            }
        }
    }
}

// ------------------------------
// MODIFIER résultat (POST)
// ------------------------------
if ($action === 'edit' && isset($_POST['submit_edit'])) {
    $id_post = (int)($_POST['id'] ?? 0);
    $id_inscription = (int)($_POST['id_inscription'] ?? 0);
    $id_semestre = (int)($_POST['id_semestre'] ?? 0);
    $decision_new = trim($_POST['decision'] ?? "");
    $mention_new  = trim($_POST['mention'] ?? "");

    if ($id_post <= 0 || $id_inscription <= 0 || $id_semestre <= 0 || $decision_new === "") {
        $err = "❌ Champs obligatoires manquants.";
    } elseif (!in_array($decision_new, $DECISIONS, true)) {
        $err = "❌ Décision invalide.";
    } else {
        if ($decision_new !== "Admis") $mention_new = "";
        if ($mention_new !== "" && !in_array($mention_new, $MENTIONS, true)) {
            $err = "❌ Mention invalide.";
        } else {
            // vérifier doublon autre que l'enregistrement actuel
            $check = $conn->prepare("SELECT id_resultat FROM resultat WHERE id_inscription=? AND id_semestre=? AND id_resultat<>?");
            $check->bind_param("iii", $id_inscription, $id_semestre, $id_post);
            $check->execute();
            $dup = $check->get_result()->fetch_assoc();

            if ($dup) {
                $err = "❌ Un autre résultat existe déjà pour cette inscription et ce semestre.";
            } else {
                $stmt = $conn->prepare("UPDATE resultat SET decision=?, mention=?, id_inscription=?, id_semestre=? WHERE id_resultat=?");
                $stmt->bind_param("ssiii", $decision_new, $mention_new, $id_inscription, $id_semestre, $id_post);

                if ($stmt->execute()) {
                    redirect("resultats.php?msg=edit_ok");
                } else {
                    $err = "❌ Erreur de modification : " . h($conn->error);
                }
            }
        }
    }
}

// ------------------------------
// SUPPRIMER résultat (GET)
// ------------------------------
if ($action === 'delete' && $id > 0) {
    $stmt = $conn->prepare("DELETE FROM resultat WHERE id_resultat=?");
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) {
        redirect("resultats.php?msg=del_ok");
    } else {
        $err = "❌ Erreur de suppression : " . h($conn->error);
    }
}

// ------------------------------
// Messages rapides
// ------------------------------
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'add_ok')  $msg = "✅ Résultat ajouté avec succès.";
    if ($_GET['msg'] === 'edit_ok') $msg = "✅ Résultat modifié avec succès.";
    if ($_GET['msg'] === 'del_ok')  $msg = "✅ Résultat supprimé.";
}

// ------------------------------
// Données pour filtres (filière / année / semestre)
// ------------------------------
$filieres = $conn->query("SELECT id_filiere, code, intitule FROM filiere ORDER BY intitule");
$annees   = $conn->query("SELECT id_annee, libelle FROM annee_academique ORDER BY date_debut DESC");
$semestres= $conn->query("
    SELECT s.id_semestre, s.code, s.ordre, a.libelle AS annee_libelle
    FROM semestre s
    JOIN annee_academique a ON a.id_annee = s.id_annee
    ORDER BY a.date_debut DESC, s.ordre ASC
");

// ------------------------------
// Données pour AJOUT / EDIT : inscriptions (avec infos étudiant/filière/année)
// ------------------------------
$inscriptionsList = $conn->query("
    SELECT
      i.id_inscription,
      e.matricule,
      e.cne,
      CONCAT(e.nom,' ',e.prenom) AS etudiant,
      f.intitule AS filiere,
      a.libelle  AS annee,
      i.statut_inscription
    FROM inscription i
    JOIN etudiant e ON e.id_etudiant = i.id_etudiant
    JOIN filiere f ON f.id_filiere = i.id_filiere
    JOIN annee_academique a ON a.id_annee = i.id_annee
    ORDER BY i.id_inscription DESC
");

// ------------------------------
// VIEW: Détails résultat + notes/absences (enrichi)
// ------------------------------
$resultat = null;
$notes = null;
$absences = null;
$stats = null;

if ($action === 'view' && $id > 0) {
    $stmt = $conn->prepare("
        SELECT
          r.*,
          i.id_filiere, i.id_annee,
          e.matricule, e.cne, e.cni, e.nom, e.prenom, e.email, e.telephone,
          f.intitule AS filiere,
          a.libelle  AS annee,
          s.code AS sem_code, s.ordre AS sem_ordre, s.date_debut AS sem_debut, s.date_fin AS sem_fin
        FROM resultat r
        JOIN inscription i ON i.id_inscription = r.id_inscription
        JOIN etudiant e ON e.id_etudiant = i.id_etudiant
        JOIN filiere f ON f.id_filiere = i.id_filiere
        JOIN annee_academique a ON a.id_annee = i.id_annee
        JOIN semestre s ON s.id_semestre = r.id_semestre
        WHERE r.id_resultat=?
    ");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $resultat = $stmt->get_result()->fetch_assoc();

    if ($resultat) {
        // Notes par module (moyenne simple des notes du module pour cette inscription)
        $stmtN = $conn->prepare("
            SELECT
              m.code, m.intitule, m.coefficient, m.credits,
              ROUND(AVG(n.valeur), 2) AS moyenne_module,
              COUNT(*) AS nb_notes
            FROM note n
            JOIN module m ON m.id_module = n.id_module
            WHERE n.id_inscription = ?
            GROUP BY m.id_module
            ORDER BY m.intitule
        ");
        $stmtN->bind_param("i", $resultat['id_inscription']);
        $stmtN->execute();
        $notes = $stmtN->get_result();

        // Absences associées
        $stmtA = $conn->prepare("
            SELECT
              a.date_absence, a.justifiee, a.motif,
              m.code AS mod_code, m.intitule AS mod_intitule
            FROM absence a
            JOIN module m ON m.id_module = a.id_module
            WHERE a.id_inscription = ?
            ORDER BY a.date_absence DESC
        ");
        $stmtA->bind_param("i", $resultat['id_inscription']);
        $stmtA->execute();
        $absences = $stmtA->get_result();

        // Statistiques: moyenne pondérée (coeff) à partir des moyennes de modules
        // (approximation utile pour l'affichage ; la décision reste manuelle)
        $stmtS = $conn->prepare("
            SELECT
              ROUND(
                SUM(t.moy * t.coeff) / NULLIF(SUM(t.coeff), 0)
              , 2) AS moyenne_ponderee,
              SUM(t.coeff) AS total_coeff,
              SUM(t.credits) AS total_credits
            FROM (
              SELECT
                m.coefficient AS coeff,
                m.credits AS credits,
                AVG(n.valeur) AS moy
              FROM note n
              JOIN module m ON m.id_module = n.id_module
              WHERE n.id_inscription = ?
              GROUP BY m.id_module
            ) t
        ");
        $stmtS->bind_param("i", $resultat['id_inscription']);
        $stmtS->execute();
        $stats = $stmtS->get_result()->fetch_assoc();
    }
}

// ------------------------------
// VIEW: Edit load resultat
// ------------------------------
$editResultat = null;
if ($action === 'edit' && $id > 0 && !isset($_POST['submit_edit'])) {
    $stmt = $conn->prepare("SELECT * FROM resultat WHERE id_resultat=?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $editResultat = $stmt->get_result()->fetch_assoc();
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
             OR e.nom LIKE CONCAT('%', ?, '%')
             OR e.prenom LIKE CONCAT('%', ?, '%'))";
    $params = array_merge($params, [$q,$q,$q,$q]);
    $types .= "ssss";
}
if ($decision !== "") { $where[] = "r.decision = ?"; $params[] = $decision; $types .= "s"; }
if ($id_filiere !== null) { $where[] = "i.id_filiere = ?"; $params[] = $id_filiere; $types .= "i"; }
if ($id_annee !== null) { $where[] = "i.id_annee = ?"; $params[] = $id_annee; $types .= "i"; }
if ($id_semestre !== null) { $where[] = "r.id_semestre = ?"; $params[] = $id_semestre; $types .= "i"; }

$whereSql = $where ? ("WHERE " . implode(" AND ", $where)) : "";

// Total
$sqlCount = "
    SELECT COUNT(*) AS total
    FROM resultat r
    JOIN inscription i ON i.id_inscription = r.id_inscription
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
      r.id_resultat, r.decision, r.mention,
      r.id_inscription, r.id_semestre,
      e.matricule, CONCAT(e.nom,' ',e.prenom) AS etudiant,
      f.intitule AS filiere,
      a.libelle  AS annee,
      CONCAT(s.code,'-',s.ordre) AS semestre
    FROM resultat r
    JOIN inscription i ON i.id_inscription = r.id_inscription
    JOIN etudiant e ON e.id_etudiant = i.id_etudiant
    JOIN filiere f ON f.id_filiere = i.id_filiere
    JOIN annee_academique a ON a.id_annee = i.id_annee
    JOIN semestre s ON s.id_semestre = r.id_semestre
    $whereSql
    ORDER BY r.id_resultat DESC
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
<title>Gestion des résultats</title>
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
    .b-warn{background:#fff3e6;color:#9a4d00}
    .b-bad{background:#ffecec;color:#b00020}
    .muted{color:#6b7280;font-size:13px}
</style>
</head>
<body>

<div class="nav">
    <a href="index.php">🏠 Accueil</a>
    <a href="resultats.php">📊 Résultats</a>
    <a class="btn btn-gray" href="resultats.php?<?= h(buildQuery(['action'=>'export'])) ?>">⬇ Export CSV</a>
</div>

<div class="wrap">
    <h1>Gestion des résultats</h1>

    <?php if ($msg): ?><div class="msg ok"><?= h($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="msg bad"><?= h($err) ?></div><?php endif; ?>

    <?php if ($action === 'view' && $resultat): ?>
        <div class="card">
            <div class="topbar">
                <h2>📌 Détails résultat</h2>
                <div>
                    <a class="btn btn-dark" href="resultats.php?<?= h(buildQuery(['action'=>'edit','id'=>$resultat['id_resultat']])) ?>">✏ Modifier</a>
                    <a class="btn btn-gray" href="resultats.php">⬅ Retour</a>
                </div>
            </div>

            <p><b>Étudiant:</b> <?= h($resultat['nom']) ?> <?= h($resultat['prenom']) ?> —
               <b>Matricule:</b> <?= h($resultat['matricule']) ?> | <b>CNE:</b> <?= h($resultat['cne']) ?></p>

            <p><b>Inscription:</b> #<?= (int)$resultat['id_inscription'] ?> |
               <b>Filière:</b> <?= h($resultat['filiere']) ?> |
               <b>Année:</b> <?= h($resultat['annee']) ?></p>

            <p><b>Semestre:</b> <?= h($resultat['sem_code']) ?> (ordre <?= (int)$resultat['sem_ordre'] ?>) —
               <?= h($resultat['sem_debut']) ?> → <?= h($resultat['sem_fin']) ?></p>

            <p>
                <b>Décision:</b>
                <?php if ($resultat['decision']==='Admis'): ?>
                    <span class="badge b-ok">Admis</span>
                <?php elseif ($resultat['decision']==='Rattrapage'): ?>
                    <span class="badge b-warn">Rattrapage</span>
                <?php else: ?>
                    <span class="badge b-bad">Ajourné</span>
                <?php endif; ?>
                &nbsp;| <b>Mention:</b> <?= h($resultat['mention'] ?: '-') ?>
            </p>

            <h2>📈 Synthèse (notes / absences)</h2>
            <p class="muted">
                Moyenne pondérée (approx.) :
                <b><?= h($stats['moyenne_ponderee'] ?? '-') ?></b>
                — Total coeff: <b><?= h($stats['total_coeff'] ?? '-') ?></b>
                — Total crédits: <b><?= h($stats['total_credits'] ?? '-') ?></b>
            </p>

            <h2>🧾 Notes par module (inscription)</h2>
            <?php if ($notes && $notes->num_rows > 0): ?>
                <table>
                    <tr><th>Module</th><th>Coeff</th><th>Crédits</th><th>Nb notes</th><th>Moyenne</th></tr>
                    <?php while($n = $notes->fetch_assoc()): ?>
                        <tr>
                            <td><?= h($n['intitule']) ?> (<?= h($n['code']) ?>)</td>
                            <td><?= h($n['coefficient']) ?></td>
                            <td><?= h($n['credits']) ?></td>
                            <td><?= h($n['nb_notes']) ?></td>
                            <td><b><?= h($n['moyenne_module']) ?></b></td>
                        </tr>
                    <?php endwhile; ?>
                </table>
                <p class="muted">⚠ Les notes sont agrégées par module (AVG). La décision reste celle saisie dans le résultat.</p>
            <?php else: ?>
                <p class="muted">Aucune note trouvée pour cette inscription.</p>
            <?php endif; ?>

            <h2>🚫 Absences (inscription)</h2>
            <?php if ($absences && $absences->num_rows > 0): ?>
                <table>
                    <tr><th>Date</th><th>Module</th><th>Justifiée</th><th>Motif</th></tr>
                    <?php while($a = $absences->fetch_assoc()): ?>
                        <tr>
                            <td><?= h($a['date_absence']) ?></td>
                            <td><?= h($a['mod_intitule']) ?> (<?= h($a['mod_code']) ?>)</td>
                            <td><?= $a['justifiee'] ? "Oui" : "Non" ?></td>
                            <td><?= h($a['motif'] ?? '-') ?></td>
                        </tr>
                    <?php endwhile; ?>
                </table>
            <?php else: ?>
                <p class="muted">Aucune absence trouvée pour cette inscription.</p>
            <?php endif; ?>
        </div>

    <?php elseif ($action === 'edit' && $editResultat): ?>
        <div class="card">
            <div class="topbar">
                <h2>✏ Modifier résultat</h2>
                <a class="btn btn-gray" href="resultats.php">⬅ Retour</a>
            </div>

            <form method="post" action="resultats.php?action=edit&id=<?= (int)$editResultat['id_resultat'] ?>">
                <input type="hidden" name="id" value="<?= (int)$editResultat['id_resultat'] ?>">

                <label>Inscription *</label>
                <select name="id_inscription" required>
                    <?php
                    // Recharger inscriptions (résultat précédent du query)
                    $insc2 = $conn->query("
                        SELECT i.id_inscription, e.matricule, CONCAT(e.nom,' ',e.prenom) AS etudiant,
                               f.intitule AS filiere, a.libelle AS annee, i.statut_inscription
                        FROM inscription i
                        JOIN etudiant e ON e.id_etudiant = i.id_etudiant
                        JOIN filiere f ON f.id_filiere = i.id_filiere
                        JOIN annee_academique a ON a.id_annee = i.id_annee
                        ORDER BY i.id_inscription DESC
                    ");
                    while($i = $insc2->fetch_assoc()):
                        $selected = ((int)$editResultat['id_inscription'] === (int)$i['id_inscription']) ? 'selected' : '';
                    ?>
                        <option value="<?= (int)$i['id_inscription'] ?>" <?= $selected ?>>
                            #<?= (int)$i['id_inscription'] ?> — <?= h($i['matricule']) ?> — <?= h($i['etudiant']) ?> — <?= h($i['filiere']) ?> — <?= h($i['annee']) ?> (<?= h($i['statut_inscription']) ?>)
                        </option>
                    <?php endwhile; ?>
                </select>

                <label>Semestre *</label>
                <select name="id_semestre" required>
                    <?php
                    $sem2 = $conn->query("
                        SELECT s.id_semestre, s.code, s.ordre, a.libelle AS annee_libelle
                        FROM semestre s
                        JOIN annee_academique a ON a.id_annee = s.id_annee
                        ORDER BY a.date_debut DESC, s.ordre ASC
                    ");
                    while($s = $sem2->fetch_assoc()):
                        $selected = ((int)$editResultat['id_semestre'] === (int)$s['id_semestre']) ? 'selected' : '';
                    ?>
                        <option value="<?= (int)$s['id_semestre'] ?>" <?= $selected ?>>
                            <?= h($s['annee_libelle']) ?> — <?= h($s['code']) ?> (ordre <?= (int)$s['ordre'] ?>)
                        </option>
                    <?php endwhile; ?>
                </select>

                <div class="row">
                    <div>
                        <label>Décision *</label>
                        <select name="decision" required>
                            <?php foreach($DECISIONS as $d): ?>
                                <option value="<?= h($d) ?>" <?= ($editResultat['decision']===$d?'selected':'') ?>><?= h($d) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="muted">Si décision ≠ Admis → mention sera ignorée.</p>
                    </div>
                    <div>
                        <label>Mention (si Admis)</label>
                        <select name="mention">
                            <option value="">— Aucune —</option>
                            <?php foreach($MENTIONS as $m): ?>
                                <option value="<?= h($m) ?>" <?= ($editResultat['mention']===$m?'selected':'') ?>><?= h($m) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <button type="submit" name="submit_edit">Enregistrer</button>
            </form>
        </div>

    <?php else: ?>
        <div class="grid">
            <div class="card">
                <h2>➕ Ajouter un résultat</h2>
                <form method="post" action="resultats.php?action=add">

                    <label>Inscription *</label>
                    <select name="id_inscription" required>
                        <option value="">— Choisir —</option>
                        <?php while($i = $inscriptionsList->fetch_assoc()): ?>
                            <option value="<?= (int)$i['id_inscription'] ?>">
                                #<?= (int)$i['id_inscription'] ?> — <?= h($i['matricule']) ?> (<?= h($i['cne']) ?>) — <?= h($i['etudiant']) ?> — <?= h($i['filiere']) ?> — <?= h($i['annee']) ?> (<?= h($i['statut_inscription']) ?>)
                            </option>
                        <?php endwhile; ?>
                    </select>

                    <label>Semestre *</label>
                    <select name="id_semestre" required>
                        <option value="">— Choisir —</option>
                        <?php
                        // Refaire un query car $semestres a été consommé par fetch lors du filtre plus bas
                        $semAdd = $conn->query("
                            SELECT s.id_semestre, s.code, s.ordre, a.libelle AS annee_libelle
                            FROM semestre s
                            JOIN annee_academique a ON a.id_annee = s.id_annee
                            ORDER BY a.date_debut DESC, s.ordre ASC
                        ");
                        while($s = $semAdd->fetch_assoc()):
                        ?>
                            <option value="<?= (int)$s['id_semestre'] ?>">
                                <?= h($s['annee_libelle']) ?> — <?= h($s['code']) ?> (ordre <?= (int)$s['ordre'] ?>)
                            </option>
                        <?php endwhile; ?>
                    </select>

                    <div class="row">
                        <div>
                            <label>Décision *</label>
                            <select name="decision" required>
                                <option value="">— Choisir —</option>
                                <?php foreach($DECISIONS as $d): ?>
                                    <option value="<?= h($d) ?>"><?= h($d) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="muted">Doublon interdit: même inscription + même semestre.</p>
                        </div>
                        <div>
                            <label>Mention (si Admis)</label>
                            <select name="mention">
                                <option value="">— Aucune —</option>
                                <?php foreach($MENTIONS as $m): ?>
                                    <option value="<?= h($m) ?>"><?= h($m) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <button type="submit" name="submit_add">Ajouter</button>
                </form>
            </div>

            <div class="card">
                <h2>🔍 Recherche & filtres</h2>
                <form method="get" action="resultats.php">
                    <label>Recherche (matricule, CNE, nom, prénom)</label>
                    <input name="q" value="<?= h($q) ?>" placeholder="Ex: ETU-2022..., R111..., Alaoui...">

                    <div class="row">
                        <div>
                            <label>Décision</label>
                            <select name="decision">
                                <option value="">Toutes</option>
                                <?php foreach($DECISIONS as $d): ?>
                                    <option value="<?= h($d) ?>" <?= ($decision===$d?'selected':'') ?>><?= h($d) ?></option>
                                <?php endforeach; ?>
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
                                <?php while($a = $annees->fetch_assoc()): ?>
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
                                // refaire un query semestres pour filtre (car on l'a déjà itéré)
                                $semFiltre = $conn->query("
                                    SELECT s.id_semestre, s.code, s.ordre, a.libelle AS annee_libelle
                                    FROM semestre s
                                    JOIN annee_academique a ON a.id_annee = s.id_annee
                                    ORDER BY a.date_debut DESC, s.ordre ASC
                                ");
                                while($s = $semFiltre->fetch_assoc()):
                                ?>
                                    <option value="<?= (int)$s['id_semestre'] ?>" <?= ($id_semestre===(int)$s['id_semestre'])?'selected':'' ?>>
                                        <?= h($s['annee_libelle']) ?> — <?= h($s['code']) ?> (ordre <?= (int)$s['ordre'] ?>)
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                    </div>

                    <button type="submit">Appliquer</button>
                    <p class="muted">Les filtres utilisent RESULTAT + INSCRIPTION (JOIN).</p>
                </form>
            </div>
        </div>

        <div class="card" style="margin-top:16px;">
            <div class="topbar">
                <h2>📋 Liste des résultats</h2>
                <div class="muted">Total: <b><?= (int)$total ?></b></div>
            </div>

            <table>
                <tr>
                    <th>ID</th><th>Étudiant</th><th>Matricule</th>
                    <th>Filière</th><th>Année</th><th>Semestre</th>
                    <th>Décision</th><th>Mention</th><th>Actions</th>
                </tr>

                <?php while($r = $list->fetch_assoc()): ?>
                    <tr>
                        <td><?= (int)$r['id_resultat'] ?></td>
                        <td><?= h($r['etudiant']) ?></td>
                        <td><?= h($r['matricule']) ?></td>
                        <td><?= h($r['filiere']) ?></td>
                        <td><?= h($r['annee']) ?></td>
                        <td><?= h($r['semestre']) ?></td>
                        <td>
                            <?php if ($r['decision']==='Admis'): ?>
                                <span class="badge b-ok">Admis</span>
                            <?php elseif ($r['decision']==='Rattrapage'): ?>
                                <span class="badge b-warn">Rattrapage</span>
                            <?php else: ?>
                                <span class="badge b-bad">Ajourné</span>
                            <?php endif; ?>
                        </td>
                        <td><?= h($r['mention'] ?: '-') ?></td>
                        <td>
                            <a class="btn btn-dark" href="resultats.php?<?= h(buildQuery(['action'=>'view','id'=>$r['id_resultat']])) ?>">👁</a>
                            <a class="btn btn-gray" href="resultats.php?<?= h(buildQuery(['action'=>'edit','id'=>$r['id_resultat']])) ?>">✏</a>
                            <a class="btn btn-red"
                               href="resultats.php?<?= h(buildQuery(['action'=>'delete','id'=>$r['id_resultat']])) ?>"
                               onclick="return confirm('Supprimer ce résultat ?');">🗑</a>
                        </td>
                    </tr>
                <?php endwhile; ?>
            </table>

            <div class="pagination">
                <span class="muted">Page <?= (int)$page ?> / <?= (int)$totalPages ?></span>
                <?php if ($page > 1): ?>
                    <a class="btn btn-gray" href="resultats.php?<?= h(buildQuery(['page'=>$page-1])) ?>">◀</a>
                <?php endif; ?>
                <?php if ($page < $totalPages): ?>
                    <a class="btn btn-gray" href="resultats.php?<?= h(buildQuery(['page'=>$page+1])) ?>">▶</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

</body>
</html>
