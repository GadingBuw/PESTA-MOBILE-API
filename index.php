<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST');
header('Access-Control-Allow-Headers: Content-Type');

// 1. KONEKSI DATABASE
$conn = new mysqli("localhost", "root", "", "db_pesta");

if ($conn->connect_error) {
    echo json_encode(["status" => "error", "message" => "Koneksi Database Gagal"]);
    exit();
}

$action = $_GET['action'] ?? '';
$today = date("Y-m-d");

// --- 1. ACTION: GET REPORT (Untuk Laporan PDF Bulanan) ---
if ($action == 'get_report') {
    $bulan = $_GET['bulan'] ?? ''; 
    $tahun = $_GET['tahun'] ?? ''; 
    $sql = "SELECT * FROM pesta_tasks 
            WHERE MONTH(tgl_pasang) = '$bulan' AND YEAR(tgl_pasang) = '$tahun' 
            ORDER BY tgl_pasang ASC";
    $result = $conn->query($sql);
    $data = [];
    while($row = $result->fetch_assoc()) { $data[] = $row; }
    echo json_encode($data);
}

// --- 2. ACTION: GET TECH CALENDAR (Untuk Kelola Teknisi/Jadwal Merah) ---
else if ($action == 'get_tech_calendar') {
    $teknisi = $_GET['teknisi'] ?? '';
    $sql = "SELECT tgl, SUM(jml) as total FROM (
                SELECT tgl_pasang as tgl, COUNT(*) as jml FROM pesta_tasks 
                WHERE teknisi = '$teknisi' AND status != 'Selesai' GROUP BY tgl_pasang
                UNION ALL
                SELECT tgl_bongkar as tgl, COUNT(*) as jml FROM pesta_tasks 
                WHERE teknisi = '$teknisi' AND status != 'Selesai' GROUP BY tgl_bongkar
            ) as combined GROUP BY tgl";
    $result = $conn->query($sql);
    $data = [];
    while($row = $result->fetch_assoc()) { $data[$row['tgl']] = (int)$row['total']; }
    echo json_encode($data);
}

// --- 3. ACTION: GET MONITORING (Untuk Admin Monitoring Progress) ---
else if ($action == 'get_monitoring') {
    $sql = "SELECT 
                teknisi, 
                COUNT(*) as total_tugas,
                SUM(CASE WHEN status = 'Selesai' THEN 1 ELSE 0 END) as selesai,
                SUM(CASE WHEN (status = 'Menunggu Pemasangan' AND tgl_pasang < '$today') OR (status = 'Menunggu Pembongkaran' AND tgl_bongkar < '$today') THEN 1 ELSE 0 END) as terlambat,
                SUM(CASE WHEN (status = 'Menunggu Pemasangan' AND tgl_pasang >= '$today') OR (status = 'Menunggu Pembongkaran' AND tgl_bongkar >= '$today') THEN 1 ELSE 0 END) as pending
            FROM pesta_tasks 
            GROUP BY teknisi";
    $result = $conn->query($sql);
    $data = [];
    while($row = $result->fetch_assoc()) { 
        $active_tasks = (int)$row['pending'] + (int)$row['terlambat'];
        $row['kapasitas'] = ($active_tasks >= 2) ? "Jadwal Penuh" : "Tersedia";
        $row['progress'] = (int)$row['terlambat']; 
        $data[] = $row; 
    }
    echo json_encode($data);
}

// --- 4. ACTION: GET BUSY TEKNISI (Filter saat Admin Input Tugas) ---
else if ($action == 'get_busy_teknisi') {
    $tgl = $_GET['tanggal'] ?? '';
    $sql = "SELECT teknisi FROM (
                SELECT teknisi, COUNT(*) as jml FROM (
                    SELECT teknisi, tgl_pasang as tgl FROM pesta_tasks WHERE status != 'Selesai'
                    UNION ALL
                    SELECT teknisi, tgl_bongkar as tgl FROM pesta_tasks WHERE status != 'Selesai'
                ) as t WHERE t.tgl = '$tgl' GROUP BY teknisi HAVING jml >= 2
            ) as busy";
    $result = $conn->query($sql);
    $busy_list = [];
    while($row = $result->fetch_assoc()) { $busy_list[] = $row['teknisi']; }
    echo json_encode($busy_list);
}

// --- 5. ACTION: GET ALL TASKS (Daftar Tugas Beranda Teknisi) ---
else if ($action == 'get_all_tasks') {
    $teknisi = $_GET['teknisi'] ?? '';
    $sql = "SELECT *, 
            CASE 
                WHEN (status = 'Menunggu Pemasangan' AND tgl_pasang < '$today') OR (status = 'Menunggu Pembongkaran' AND tgl_bongkar < '$today') THEN 1
                ELSE 0 
            END as is_telat
            FROM pesta_tasks 
            WHERE teknisi = '$teknisi' AND status != 'Selesai' 
            ORDER BY is_telat DESC, tgl_pasang ASC";
    $result = $conn->query($sql);
    $data = [];
    while($row = $result->fetch_assoc()) { $data[] = $row; }
    echo json_encode($data);
}

// --- 6. ACTION: GET HISTORY (Riwayat Kerja Teknisi) ---
else if ($action == 'get_history') {
    $teknisi = $_GET['teknisi'] ?? '';
    $sql = "SELECT *, 
            CASE 
                WHEN (status = 'Menunggu Pemasangan' AND tgl_pasang < '$today') OR (status = 'Menunggu Pembongkaran' AND tgl_bongkar < '$today') THEN 1
                ELSE 0 
            END as is_telat
            FROM pesta_tasks WHERE teknisi = '$teknisi' ORDER BY id DESC";
    $result = $conn->query($sql);
    $data = [];
    while($row = $result->fetch_assoc()) { $data[] = $row; }
    echo json_encode($data);
}

// --- 7. ACTION: COMPLETE TASK (Update Tugas & Upload Foto) ---
else if ($action == 'complete_task') {
    $id = $_POST['id'] ?? '';
    $curr = $_POST['current_status'] ?? '';
    $img = time() . "_" . $_FILES['foto']['name'];
    if (move_uploaded_file($_FILES['foto']['tmp_name'], "uploads/" . $img)) {
        $status_baru = ($curr == 'Menunggu Pemasangan') ? 'Menunggu Pembongkaran' : 'Selesai';
        $kolom_foto = ($curr == 'Menunggu Pemasangan') ? 'foto_pemasangan' : 'foto_pembongkaran';
        $sql = "UPDATE pesta_tasks SET status='$status_baru', $kolom_foto='$img' WHERE id=$id";
        $conn->query($sql);
        echo json_encode(["status" => "success"]);
    }
}

// --- 8. ACTION: ADD TASK (Input Penugasan Rill Agenda PLN) ---
else if ($action == 'add_task') {
    $id_pel = $_POST['id_pelanggan']; $nama = $_POST['nama_pelanggan']; $alamat = $_POST['alamat'];
    $daya = $_POST['daya']; $tgl_p = $_POST['tgl_pasang']; $tgl_b = $_POST['tgl_bongkar'];
    $teknisi = $_POST['teknisi']; $lat = $_POST['latitude']; $lng = $_POST['longitude'];
    $sql = "INSERT INTO pesta_tasks (id_pelanggan, nama_pelanggan, alamat, daya, tgl_pasang, tgl_bongkar, teknisi, latitude, longitude, status) 
            VALUES ('$id_pel', '$nama', '$alamat', '$daya', '$tgl_p', '$tgl_b', '$teknisi', '$lat', '$lng', 'Menunggu Pemasangan')";
    if ($conn->query($sql)) echo json_encode(["status" => "success"]);
}

// --- 9. ACTION: GET ADMIN STATS (Dashboard Beranda Admin) ---
else if ($action == 'get_admin_stats') {
    $selesai = $conn->query("SELECT COUNT(*) as total FROM pesta_tasks WHERE status = 'Selesai'")->fetch_assoc()['total'];
    $progress = $conn->query("SELECT COUNT(*) as total FROM pesta_tasks WHERE status = 'Menunggu Pembongkaran'")->fetch_assoc()['total'];
    $pending = $conn->query("SELECT COUNT(*) as total FROM pesta_tasks WHERE status = 'Menunggu Pemasangan'")->fetch_assoc()['total'];
    echo json_encode(["selesai" => $selesai ?? 0, "progress" => $progress ?? 0, "pending" => $pending ?? 0]);
}

// --- 10. ACTION: GET STATS (Statistik di Profil Teknisi) ---
else if ($action == 'get_stats') {
    $teknisi = $_GET['teknisi'] ?? ''; $m = date('m'); $y = date('Y');
    $sql = "SELECT COUNT(*) as total FROM pesta_tasks WHERE teknisi = '$teknisi' AND status = 'Selesai' AND MONTH(tgl_pasang) = '$m' AND YEAR(tgl_pasang) = '$y'";
    $row = $conn->query($sql)->fetch_assoc();
    echo json_encode(["total_selesai" => $row['total'] ?? 0]);
}

$conn->close();
?>