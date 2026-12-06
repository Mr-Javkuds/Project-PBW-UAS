<?php

//memulai session
session_start();

//menghancurkan session
session_destroy();

//mengarahkan kembali ke halaman login
header("location:login.php"); 
?>