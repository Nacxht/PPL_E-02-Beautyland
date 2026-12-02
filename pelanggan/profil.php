<?php
session_start();

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'pelanggan') {
    header("Location: ../login.php");
    exit;
}

require_once __DIR__ . '/../includes/conn.php';

$id_pelanggan = $_SESSION['id_pelanggan'];


// ==========================
// AMBIL DATA PROFIL SAAT INI
// ==========================
$stmt_profil = $conn->prepare("SELECT * FROM pelanggan WHERE id_pelanggan = ?");
$stmt_profil->bind_param("i", $id_pelanggan);
$stmt_profil->execute();
$data = $stmt_profil->get_result()->fetch_assoc() ?? [];


// ==========================
// UPDATE PROFIL
// ==========================
if (isset($_POST['update'])) {

    $nama = trim($_POST['nama'] ?? '');
    $no_hp = trim($_POST['no_hp'] ?? '');
    $alamat = trim($_POST['alamat'] ?? '');

    $ada_foto = isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK && !empty($_FILES['foto']['name']);

    $ada_perubahan = (
        $nama !== ($data['nama'] ?? '') ||
        $no_hp !== ($data['no_hp'] ?? '') ||
        $alamat !== ($data['alamat'] ?? '') ||
        $ada_foto
    );

    if ($ada_perubahan) {
        $update = false;

        if ($ada_foto) {
            $foto = basename($_FILES['foto']['name']);
            $tmp  = $_FILES['foto']['tmp_name'];
            $ext  = strtolower(pathinfo($foto, PATHINFO_EXTENSION));
            $allowed_ext = ['jpg', 'jpeg', 'png', 'webp'];

            if (!in_array($ext, $allowed_ext, true) || @getimagesize($tmp) === false) {
                $error = "Format foto harus berupa gambar JPG, JPEG, PNG, atau WEBP!";
            } else {
                $nama_foto = time() . "_" . preg_replace('/[^a-zA-Z0-9._-]/', '_', $foto);
                $upload_dir = __DIR__ . "/../assets/gambar/profil/";

                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }

                if (move_uploaded_file($tmp, $upload_dir . $nama_foto)) {
                    if (!empty($data['foto']) && file_exists($upload_dir . $data['foto'])) {
                        unlink($upload_dir . $data['foto']);
                    }

                    $stmt_update = $conn->prepare("
                        UPDATE pelanggan 
                        SET nama = ?, no_hp = ?, alamat = ?, foto = ?
                        WHERE id_pelanggan = ?
                    ");
                    $stmt_update->bind_param("ssssi", $nama, $no_hp, $alamat, $nama_foto, $id_pelanggan);
                    $update = $stmt_update->execute();
                } else {
                    $error = "Gagal mengunggah foto profil.";
                }
            }
        } else {
            $stmt_update = $conn->prepare("
                UPDATE pelanggan 
                SET nama = ?, no_hp = ?, alamat = ?
                WHERE id_pelanggan = ?
            ");
            $stmt_update->bind_param("sssi", $nama, $no_hp, $alamat, $id_pelanggan);
            $update = $stmt_update->execute();
        }

        if ($update) {
            $sukses = "Profil berhasil diperbarui!";
            $stmt_profil->execute();
            $data = $stmt_profil->get_result()->fetch_assoc() ?? [];
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>

<meta charset="UTF-8">

<title>Profil Saya - Beautyland</title>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">

<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/global.css">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/sidebar.css">

<style>

body{
    font-family:'DM Sans',sans-serif;
    background:#fbf6f8;
    display:flex;
    
}

.main{
    flex:1;
    padding:40px;
    height:100vh;
    overflow-y:auto;
}

.header-text h1{
    font-family:'Playfair Display',serif;
    font-size:30px;
    color:#1a0a12;
    margin-bottom:6px;
}

.card-box{
    background:white;
    border-radius:20px;
    padding:35px;
    box-shadow:0 4px 15px rgba(0,0,0,0.03);
    width:100%;
    margin-top:20px;
}

.card-content{
    max-width:700px;
    margin:0 auto;
}

.profile-photo{
    text-align:center;
    margin-bottom:30px;
}

.avatar-edit-wrap{
    position:relative;
    display:inline-block;
    width:130px;
    height:130px;
    border-radius:50%;
    overflow:hidden;
    border:5px solid #ffe4ee;
    cursor:pointer;
}

.avatar-edit-wrap img{
    width:100%;
    height:100%;
    object-fit:cover;
    display:block;
    transition:transform 0.25s ease;
}

.avatar-edit-wrap:hover img{
    transform:scale(1.05);
}

.avatar-overlay{
    position:absolute;
    inset:0;
    background:rgba(26, 10, 18, 0.5);
    display:flex;
    flex-direction:column;
    align-items:center;
    justify-content:center;
    gap:4px;
    color:#ffffff;
    opacity:0;
    transition:opacity 0.25s ease;
    font-size:12px;
    font-weight:600;
}

.avatar-edit-wrap:hover .avatar-overlay{
    opacity:1;
}

.profile-photo h3{
    margin-top:15px;
    color:#1a0a12;
}

.form-group{
    margin-bottom:18px;
}

.form-group label{
    display:block;
    margin-bottom:8px;
    color:#1a0a12;
    font-weight:600;
    font-size:13px;
}

.form-control{
    width:100%;
    padding:13px;
    border:1px solid #eee;
    border-radius:12px;
    font-family:'DM Sans',sans-serif;
    background:#fbf6f8;
    outline:none;
}

textarea.form-control{
    resize:vertical;
    height:90px;
}

.btn-submit{
    background:#ff4f81;
    color:white;
    border:none;
    padding:13px 25px;
    border-radius:12px;
    cursor:pointer;
    font-weight:600;
    margin-top:10px;
    width:100%;
}

.btn-submit:not(:disabled):hover{
    background:#e63f75;
}

.btn-submit:disabled{
    background:#f5b8c9;
    cursor:not-allowed;
    opacity:0.7;
}

.alert-success{
    background:#eaffea;
    color:#2ecc71;
    padding:14px;
    border-radius:12px;
    margin-bottom:20px;
    font-size:13px;
}

.alert-error{
    background:#ffe4e6;
    color:#be123c;
    padding:14px;
    border-radius:12px;
    margin-bottom:20px;
    font-size:13px;
}

</style>

</head>

<body>

<?php require_once __DIR__ . '/../includes/sidebar_user.php'; ?>

<div class="main">

    <div class="header-text">
        <h1>Profil Saya</h1>
    </div>

    <div class="card-box">

        <div class="card-content">

        <?php if(isset($sukses)){ ?>

            <div class="alert-success">
                <?= $sukses; ?>
            </div>

        <?php } ?>

        <?php if(isset($error)){ ?>

            <div class="alert-error">
                <?= $error; ?>
            </div>

        <?php } ?>


        <!-- FOTO PROFIL -->
        <div class="profile-photo">

            <?php
            $foto_url = !empty($data['foto'])
                ? BASE_URL . '/assets/gambar/profil/' . htmlspecialchars($data['foto'])
                : BASE_URL . '/assets/gambar/mawa.webp';
            ?>

            <label for="foto" class="avatar-edit-wrap" title="Ubah Foto Profil">
                <img id="preview-foto" src="<?= $foto_url; ?>" alt="Foto Profil">
                <span class="avatar-overlay">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                        <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                    </svg>
                    <span>Ubah Foto</span>
                </span>
            </label>

            <h3><?= htmlspecialchars($data['nama'] ?? ''); ?></h3>

        </div>


        <!-- FORM -->
        <form action="" method="POST" enctype="multipart/form-data">

            <input
                type="file"
                name="foto"
                id="foto"
                accept="image/jpeg,image/png,image/webp"
                hidden
            >

            <div class="form-group">

                <label>Email</label>

                <input 
                    type="text"
                    class="form-control"
                    value="<?= htmlspecialchars($data['email'] ?? ''); ?>"
                    readonly
                    style="background:#eee; color:#888;"
                >

            </div>

            <div class="form-group">

                <label>Nama Lengkap</label>

                <input 
                    type="text"
                    name="nama"
                    id="nama"
                    class="form-control"
                    value="<?= htmlspecialchars($data['nama'] ?? ''); ?>"
                    required
                >

            </div>


            <div class="form-group">

                <label>Nomor HP</label>

                <input 
                    type="text"
                    name="no_hp"
                    id="no_hp"
                    class="form-control"
                    value="<?= htmlspecialchars($data['no_hp'] ?? ''); ?>"
                    required
                >

            </div>


            <div class="form-group">

                <label>Alamat Lengkap</label>

                <textarea 
                    name="alamat"
                    id="alamat"
                    class="form-control"
                    required
                ><?= htmlspecialchars($data['alamat'] ?? ''); ?></textarea>

            </div>


            <button 
                type="submit"
                name="update"
                id="btn-submit"
                class="btn-submit"
                disabled
            >
                Simpan Perubahan
            </button>

        </form>

        </div>

    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const namaInput = document.getElementById('nama');
    const noHpInput = document.getElementById('no_hp');
    const alamatInput = document.getElementById('alamat');
    const fotoInput = document.getElementById('foto');
    const btnSubmit = document.getElementById('btn-submit');
    const previewFoto = document.getElementById('preview-foto');

    const initialNama = namaInput.value.trim();
    const initialNoHp = noHpInput.value.trim();
    const initialAlamat = alamatInput.value.trim();
    const initialFotoSrc = previewFoto.src;

    function cekPerubahan() {
        const berubah = (
            namaInput.value.trim() !== initialNama ||
            noHpInput.value.trim() !== initialNoHp ||
            alamatInput.value.trim() !== initialAlamat ||
            fotoInput.files.length > 0
        );
        btnSubmit.disabled = !berubah;
    }

    namaInput.addEventListener('input', cekPerubahan);
    noHpInput.addEventListener('input', cekPerubahan);
    alamatInput.addEventListener('input', cekPerubahan);

    fotoInput.addEventListener('change', function () {
        if (fotoInput.files && fotoInput.files[0]) {
            const reader = new FileReader();
            reader.onload = function (e) {
                previewFoto.src = e.target.result;
            };
            reader.readAsDataURL(fotoInput.files[0]);
        } else {
            previewFoto.src = initialFotoSrc;
        }
        cekPerubahan();
    });
});
</script>

</body>
</html>