<?php 
    $server = "localhost"; #se tivesse na internet seria diferente
    $user = "root";
    $pass = "";
    $bd = "dashboard";

    $conn = mysqli_connect($server,$user, $pass, $bd);

    if ($conn){
    } else {
        echo "<span='alert'>ERRO<span>";
    }


?>