<?php
require "conexao.php";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    $id = (int) ($_POST['id_projeto'] ?? 0);
    $ativo = (int) ($_POST['ativo'] ?? -1);

    if ($id > 0 && ($ativo == 0 || $ativo == 1)) {

        $sql = "UPDATE projetos SET ativo = ? WHERE id_projeto = ?";
        $stmt = mysqli_prepare($conn, $sql);

        mysqli_stmt_bind_param($stmt, "ii", $ativo, $id);
        mysqli_stmt_execute($stmt);

        mysqli_stmt_close($stmt);
    }
}

header("Location: projetos.php");
exit;