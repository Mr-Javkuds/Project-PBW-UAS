<?php
/**
 * Fungsi bantu halaman publik, dipakai bersama oleh index.php dan
 * article_filter.php agar kartu artikel selalu tampil sama.
 */

// escape output HTML
function e(?string $teks): string {
    return htmlspecialchars((string) $teks, ENT_QUOTES, 'UTF-8');
}

const NAMA_BULAN = [
    1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
];

const PESAN_ARTIKEL_KOSONG = 'Belum ada artikel. Cerita berikutnya segera menyusul.';

const IKON_MOOD = [
    'positif' => 'bi-emoji-smile',
    'netral'  => 'bi-emoji-neutral',
    'negatif' => 'bi-emoji-frown',
    'belum'   => 'bi-circle',
];

// contoh: 13 Juni 2023
function tanggal_indonesia(string $tanggal): string {
    $waktu = strtotime($tanggal);
    return date('j', $waktu) . ' ' . NAMA_BULAN[(int) date('n', $waktu)] . ' ' . date('Y', $waktu);
}

/**
 * Mengambil artikel terbaru beserta tag-nya. Jika $tag diisi,
 * hanya artikel dengan tag tersebut yang diambil.
 */
function ambil_artikel_publik(mysqli $conn, string $tag = ''): array {
    if ($tag === '') {
        $stmt = $conn->prepare("SELECT * FROM article ORDER BY tanggal DESC");
    } else {
        $stmt = $conn->prepare("SELECT article.*
                                FROM article
                                JOIN article_tags ON article_tags.article_id = article.id
                                JOIN tags ON tags.id = article_tags.tag_id
                                WHERE tags.nama = ?
                                ORDER BY article.tanggal DESC");
        $stmt->bind_param("s", $tag);
    }
    $stmt->execute();
    $daftar = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // kelompokkan tag berdasarkan id artikel
    $tags = [];
    $hasil = $conn->query("SELECT article_tags.article_id, tags.nama
                           FROM article_tags
                           JOIN tags ON tags.id = article_tags.tag_id
                           ORDER BY tags.nama");
    while ($row = $hasil->fetch_assoc()) {
        $tags[$row['article_id']][] = $row['nama'];
    }

    foreach ($daftar as &$artikel) {
        $artikel['tags'] = $tags[$artikel['id']] ?? [];
    }
    unset($artikel);

    return $daftar;
}

// mengambil nama tag yang dipakai minimal satu artikel
function ambil_tag_terpakai(mysqli $conn): array {
    $hasil = $conn->query("SELECT DISTINCT tags.nama
                           FROM tags
                           JOIN article_tags ON article_tags.tag_id = tags.id
                           ORDER BY tags.nama");
    return array_column($hasil->fetch_all(MYSQLI_ASSOC), 'nama');
}

// menampilkan semua kartu, atau pesan jika tidak ada artikel
function tampilkan_daftar_artikel(array $daftar, string $pesan_kosong): void {
    foreach ($daftar as $artikel) {
        tampilkan_kartu_artikel($artikel);
    }
    if (!$daftar) {
        echo '<div class="col-12 w-100"><p class="article-empty mb-0">' . e($pesan_kosong) . '</p></div>';
    }
}

// menampilkan satu kartu artikel
function tampilkan_kartu_artikel(array $artikel): void {
    $gambar = basename((string) $artikel['gambar']);
    $mood = (string) $artikel['mood'];
    $suasana = (string) $artikel['suasana'];
    $ringkasan = (string) $artikel['ringkasan'];
?>
        <div class="col">
          <article class="card article-card h-100">
            <?php if ($gambar !== ''): ?>
            <div class="article-photo">
              <img src="img/<?= e(rawurlencode($gambar)) ?>"
                  class="photo"
                  alt="<?= e($artikel['judul']) ?>"
                  loading="lazy">
              <span class="article-watermark">Dijepret using Vivo V25E</span>
            </div>
            <?php endif; ?>
            <div class="card-body">
              <p class="article-meta">
                  <?= e($artikel['tanggal']) ?>
              </p>
              <h3 class="card-title">
                  <?= e($artikel['judul']) ?>
              </h3>
              <?php if ($mood !== '' || $suasana !== ''): ?>
              <div class="article-moods">
                <?php if ($mood !== ''): ?>
                <span class="mood-badge mood-<?= e($mood) ?>"><i class="bi <?= e(IKON_MOOD[$mood] ?? IKON_MOOD['belum']) ?>" aria-hidden="true"></i><?= e($mood) ?></span>
                <?php endif; ?>
                <?php if ($suasana !== ''): ?>
                <span class="suasana-badge"><?= e($suasana) ?></span>
                <?php endif; ?>
              </div>
              <?php endif; ?>
              <p class="card-text">
                  <?= e($artikel['isi']) ?>
              </p>
              <?php if ($ringkasan !== ''): ?>
              <p class="article-tldr"><strong>TL;DR</strong> <?= e($ringkasan) ?></p>
              <?php endif; ?>
              <?php if ($artikel['tags']): ?>
              <div class="article-tags">
                <?php foreach ($artikel['tags'] as $tag): ?>
                <button type="button" class="tag-chip" data-tag="<?= e($tag) ?>">#<?= e($tag) ?></button>
                <?php endforeach; ?>
              </div>
              <?php endif; ?>
            </div>
            <div class="card-footer">
                Oleh <?= e($artikel['username']) ?>
            </div>
          </article>
        </div>
<?php
}
