<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Ajouter un étudiant</title>

    <style>
        body {
            font-family: Arial, sans-serif;
            background-color: #f4f6f8;
        }

        .container {
            width: 400px;
            margin: 60px auto;
            background: white;
            padding: 25px;
            border-radius: 8px;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
        }

        h2 {
            text-align: center;
            color: #333;
        }

        label {
            font-weight: bold;
        }

        input, select {
            width: 100%;
            padding: 8px;
            margin-top: 5px;
            margin-bottom: 15px;
            border-radius: 4px;
            border: 1px solid #ccc;
        }

        button {
            width: 100%;
            padding: 10px;
            background-color: #007BFF;
            color: white;
            border: none;
            border-radius: 5px;
            font-size: 16px;
            cursor: pointer;
        }

        button:hover {
            background-color: #0056b3;
        }

        .success {
            color: green;
            text-align: center;
            font-weight: bold;
        }

        .error {
            color: red;
            text-align: center;
            font-weight: bold;
        }

        .back {
            text-align: center;
            margin-top: 15px;
        }

        .back a {
            text-decoration: none;
            color: #007BFF;
            font-weight: bold;
        }

        .back a:hover {
            text-decoration: underline;
        }
    </style>
</head>

<body>

<div class="container">
    <h2>Ajouter un étudiant</h2>

    <form method="post">
        <label>Nom</label>
        <input type="text" name="nom" required>

        <label>Prénom</label>
        <input type="text" name="prenom" required>

        <label>Niveau</label>
        <select name="niveau" required>
            <option value="">-- Choisir --</option>
            <option value="L1">L1</option>
            <option value="L2">L2</option>
            <option value="L3">L3</option>
            <option value="M1">M1</option>
            <option value="M2">M2</option>
        </select>

        <label>Filière</label>
        <input type="text" name="filiere">

        <button type="submit">➕ Ajouter</button>
    </form>

    <div class="back">
        <a href="liste.php">⬅ Retour à la liste</a>
    </div>

    <?php
    if (isset($_POST['nom'])) {
        include "db.php";

        $nom = $_POST['nom'];
        $prenom = $_POST['prenom'];
        $niveau = $_POST['niveau'];
        $filiere = $_POST['filiere'];

        $sql = "INSERT INTO etudiant (nom, prenom, niveau, filiere)
                VALUES ('$nom', '$prenom', '$niveau', '$filiere')";

        if ($conn->query($sql) === TRUE) {
            echo "<p class='success'>Étudiant ajouté avec succès ✅</p>";
        } else {
            echo "<p class='error'>Erreur : " . $conn->error . "</p>";
        }

        $conn->close();
    }
    ?>
</div>

</body>
</html>
