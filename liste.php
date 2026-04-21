<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Liste des étudiants</title>
</head>
<body>

<h2>Liste des étudiants</h2>

<a href="ajouter.php">➕ Ajouter un étudiant</a>
<br><br>

<?php
include "db.php";

$sql = "SELECT id_etudiant, nom, prenom, niveau, filiere FROM etudiant";
$result = $conn->query($sql);

if ($result->num_rows > 0) {
    echo "<table border='1' cellpadding='5'>";
    echo "<tr>
            <th>ID</th>
            <th>Nom</th>
            <th>Prénom</th>
            <th>Niveau</th>
            <th>Filière</th>
          </tr>";

    while ($row = $result->fetch_assoc()) {
        echo "<tr>
                <td>{$row['id_etudiant']}</td>
                <td>{$row['nom']}</td>
                <td>{$row['prenom']}</td>
                <td>{$row['niveau']}</td>
                <td>{$row['filiere']}</td>
              </tr>";
    }
    echo "</table>";
} else {
    echo "Aucun étudiant trouvé.";
}

$conn->close();
?>

</body>
</html>
