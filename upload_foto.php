
<?php

function upload_foto($File) {

    $uploadOk = 1;
    $hasil = array();
    $message = '';

    // File properties
    $FileName = $File['name'];
    $TmpLocation = $File['tmp_name'];
    $FileSize = $File['size'];

    // Mengambil ekstensi file
    $FileExt = explode('.', $FileName);
    $FileExt = strtolower(end($FileExt));

    // Format file yang diperbolehkan
    $Allowed = array('jpg', 'png', 'gif', 'jpeg');

    // Check ukuran file
    if ($FileSize > 500000) {
        $message .= "Sorry, your file is too large, max 500KB. ";
        $uploadOk = 0;
    }

    // Check format file
    if (!in_array($FileExt, $Allowed)) {
        $message .= "Sorry, only JPG, JPEG, PNG & GIF files are allowed. ";
        $uploadOk = 0;
    }

    // Check status upload
    if ($uploadOk == 0) {

        $message .= "Sorry, your file was not uploaded. ";
        $hasil['status'] = false;

    } else {

        // Membuat nama file baru
        $NewName = date("YmdHis") . '.' . $FileExt;

        $UploadDestination = "img/" . $NewName;

        // Memindahkan file ke folder img
        if (move_uploaded_file($TmpLocation, $UploadDestination)) {

            $message .= $NewName;
            $hasil['status'] = true;

        } else {

            $message .= "Sorry, there was an error uploading your file. ";
            $hasil['status'] = false;

        }
    }

    $hasil['message'] = $message;

    return $hasil;
}

?>
