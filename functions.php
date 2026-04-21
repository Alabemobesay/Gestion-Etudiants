<?php
/* =============================
   SÉCURITÉ
============================= */
function escape($text) {
    return htmlspecialchars($text ?? '', ENT_QUOTES, 'UTF-8');
}

/* =============================
   LECTURE
============================= */
function getAllStudents($conn, $search = "") {
    if ($search !== "") {
        $sql = "SELECT * FROM etudiant
                WHERE nom LIKE ? OR prenom LIKE ? OR matricule LIKE ?
                ORDER BY id_etudiant DESC";
        $search = "%$search%";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("sss", $search, $search, $search);
    } else {
        $sql = "SELECT * FROM etudiant ORDER BY id_etudiant DESC";
        $stmt = $conn->prepare($sql);
    }
    $stmt->execute();
    return $stmt->get_result();
}

function getStudentById($conn, $id) {
    $sql = "SELECT * FROM etudiant WHERE id_etudiant = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

/* =============================
   VÉRIFICATION
============================= */
function studentExists($conn, $matricule, $cne, $cni) {
    $sql = "SELECT id_etudiant FROM etudiant
            WHERE matricule = ? OR cne = ? OR cni = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("sss", $matricule, $cne, $cni);
    $stmt->execute();
    return $stmt->get_result()->num_rows > 0;
}

/* =============================
   ÉCRITURE
============================= */
function addStudent($conn, $data) {
    $sql = "INSERT INTO etudiant
            (matricule, cne, cni, nom, prenom, date_naissance, email, telephone, statut)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Actif')";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param(
        "ssssssss",
        $data['matricule'],
        $data['cne'],
        $data['cni'],
        $data['nom'],
        $data['prenom'],
        $data['date_naissance'],
        $data['email'],
        $data['telephone']
    );
    return $stmt->execute();
}

function updateStudent($conn, $id, $email, $telephone, $statut) {
    $sql = "UPDATE etudiant
            SET email = ?, telephone = ?, statut = ?
            WHERE id_etudiant = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("sssi", $email, $telephone, $statut, $id);
    return $stmt->execute();
}

function deleteStudent($conn, $id) {
    $sql = "DELETE FROM etudiant WHERE id_etudiant = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id);
    return $stmt->execute();
}
