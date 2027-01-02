<?php

function upload_foto(array $File): array {

    // Pastikan tidak ada error upload dari PHP
    if (!isset($File['error']) || $File['error'] !== UPLOAD_ERR_OK) {
        return array(
            'status' => false,
            'message' => 'Gagal menerima file upload. Pastikan ukuran file tidak melebihi batas server.'
        );
    }

    // File properties
    $FileName = (string) ($File['name'] ?? '');
    $TmpLocation = (string) ($File['tmp_name'] ?? '');
    $FileSize = (int) ($File['size'] ?? 0);

    if ($TmpLocation === '' || !is_uploaded_file($TmpLocation)) {
        return array(
            'status' => false,
            'message' => 'Sorry, the uploaded file is unavailable.'
        );
    }

    // Mengambil ekstensi file
    $FileExt = strtolower(pathinfo($FileName, PATHINFO_EXTENSION));

    // Ekstensi dan MIME aktual yang diperbolehkan.
    $AllowedMime = array(
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'gif'  => 'image/gif',
    );

    // Check ukuran file (maks 2MB)
    if ($FileSize <= 0 || $FileSize > 2000000) {
        return array(
            'status' => false,
            'message' => 'Sorry, your file is too large, max 2MB.'
        );
    }

    if (!array_key_exists($FileExt, $AllowedMime)) {
        return array(
            'status' => false,
            'message' => 'Sorry, only JPG, JPEG, PNG & GIF files are allowed.'
        );
    }

    // Pertahankan pemeriksaan struktur gambar sebelum memeriksa MIME.
    $imageInfo = $TmpLocation !== '' ? @getimagesize($TmpLocation) : false;
    if ($imageInfo === false) {
        return array(
            'status' => false,
            'message' => 'Sorry, the uploaded file is not a valid image.'
        );
    }

    $finfo = function_exists('finfo_open') ? @finfo_open(FILEINFO_MIME_TYPE) : false;
    if ($finfo === false) {
        error_log('[Dino\'sJEPRET] Upload failed: fileinfo MIME detector is unavailable.');
        return array(
            'status' => false,
            'message' => 'Sorry, the uploaded file could not be validated.'
        );
    }

    $MimeType = @finfo_file($finfo, $TmpLocation);
    finfo_close($finfo);

    if ($MimeType !== $AllowedMime[$FileExt] || ($imageInfo['mime'] ?? '') !== $AllowedMime[$FileExt]) {
        return array(
            'status' => false,
            'message' => 'Sorry, the file content does not match its extension.'
        );
    }

    $imgDir = __DIR__ . '/img';
    if (!is_dir($imgDir) && !@mkdir($imgDir, 0755, true) && !is_dir($imgDir)) {
        error_log('[Dino\'sJEPRET] Upload failed: image directory could not be created.');
        return array(
            'status' => false,
            'message' => 'Sorry, the upload directory is unavailable.'
        );
    }

    if (!is_dir($imgDir) || !is_writable($imgDir)) {
        error_log('[Dino\'sJEPRET] Upload failed: image directory is unavailable or not writable.');
        return array(
            'status' => false,
            'message' => 'Sorry, the upload directory is unavailable.'
        );
    }

    $source = @fopen($TmpLocation, 'rb');
    if ($source === false) {
        error_log('[Dino\'sJEPRET] Upload failed: uploaded file could not be opened for reading.');
        return array(
            'status' => false,
            'message' => 'Sorry, the uploaded file could not be read.'
        );
    }

    // Buat nama acak kuat dan buka tujuan secara eksklusif.
    // Mode "x" membuat file baru secara atomik dan gagal jika path sudah ada.
    $UploadDestination = '';
    $NewName = '';
    $destination = false;

    for ($attempt = 0; $attempt < 5; $attempt++) {
        try {
            $NewName = date('YmdHis') . '_' . bin2hex(random_bytes(16)) . '.' . $FileExt;
        } catch (Throwable $error) {
            fclose($source);
            error_log('[Dino\'sJEPRET] Upload failed: secure filename generation failed.');
            return array(
                'status' => false,
                'message' => 'Sorry, a safe filename could not be generated.'
            );
        }

        $UploadDestination = $imgDir . '/' . $NewName;
        $destination = @fopen($UploadDestination, 'xb');
        if ($destination !== false) {
            break;
        }
    }

    if ($destination === false) {
        fclose($source);
        error_log('[Dino\'sJEPRET] Upload failed: could not exclusively create a unique destination file.');
        return array(
            'status' => false,
            'message' => 'Sorry, the upload destination is unavailable.'
        );
    }

    // Tulis ke handle eksklusif yang masih terbuka; tidak ada pemindahan yang
    // dapat mengganti file tujuan di antara pemeriksaan nama dan penulisan.
    $expectedSize = @filesize($TmpLocation);
    $bytesCopied = @stream_copy_to_stream($source, $destination);
    $flushSucceeded = @fflush($destination);
    $sourceCloseSucceeded = fclose($source);
    $destinationCloseSucceeded = fclose($destination);

    if ($expectedSize === false
        || $bytesCopied !== $expectedSize
        || !$flushSucceeded
        || !$sourceCloseSucceeded
        || !$destinationCloseSucceeded) {
        @unlink($UploadDestination);
        error_log('[Dino\'sJEPRET] Upload failed: writing uploaded bytes to the reserved destination did not complete.');
        return array(
            'status' => false,
            'message' => 'Sorry, there was an error uploading your file.'
        );
    }

    return array(
        'status' => true,
        'message' => $NewName
    );
}

/**
 * Menghapus file foto di folder img/ hanya jika tidak lagi dipakai
 * artikel, galeri, atau gambar tetap di halaman publik.
 * Panggil setelah baris di database diubah atau dihapus.
 */
function hapus_foto_tak_terpakai(mysqli $conn, string $namaFile): void {

    $namaFile = basename($namaFile);

    // Gambar yang ditulis langsung di index.php
    $fotoTetap = array('logo-dino.png', 'foto-profile.png', 'IMG_20250131_111430_first.jpg');

    if ($namaFile === '' || in_array($namaFile, $fotoTetap, true)) {
        return;
    }

    $stmt = $conn->prepare("SELECT
                                (SELECT COUNT(*) FROM article WHERE gambar = ?) +
                                (SELECT COUNT(*) FROM gallery WHERE gambar = ?) AS total");
    if (!$stmt) {
        return;
    }

    $stmt->bind_param("ss", $namaFile, $namaFile);
    $berhasil = $stmt->execute();
    $row = $berhasil ? $stmt->get_result()->fetch_assoc() : null;
    $stmt->close();

    // Jika ragu (query gagal), file dibiarkan
    if (!$row || (int) $row['total'] > 0) {
        return;
    }

    $path = __DIR__ . '/img/' . $namaFile;
    if (is_file($path)) {
        unlink($path);
    }
}
