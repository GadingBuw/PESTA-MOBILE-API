<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST');
header('Access-Control-Allow-Headers: Content-Type');

$conn = new mysqli("localhost", "root", "", "db_pesta");

if ($conn->connect_error) {
    echo json_encode(["status" => "error", "message" => "Koneksi Database Gagal"]);
    exit();
}

$action = $_GET['action'] ?? '';
$today = date("Y-m-d");

// --- 1. MONITORING UNTUK ADMIN (DIPERBAIKI) ---
if ($action == 'get_monitoring') {
    // Query ini menghitung statistik per teknisi secara otomatis
    $sql = "SELECT 
                teknisi, 
                COUNT(*) as total_tugas,
                SUM(CASE WHEN status = 'Selesai' THEN 1 ELSE 0 END) as selesai,
                SUM(CASE WHEN status != 'Selesai' THEN 1 ELSE 0 END) as pending
            FROM pesta_tasks 
            GROUP BY teknisi";
            
    $result = $conn->query($sql);
    $data = [];
    
    while($row = $result->fetch_assoc()) { 
        // Tambahkan logika kapasitas secara dinamis di sini
        $pending_count = (int)$row['pending'];
        $row['kapasitas'] = ($pending_count >= 2) ? "Jadwal Penuh" : "Tersedia";
        $data[] = $row; 
    }
    echo json_encode($data);
}

// --- 2. CEK TEKNISI SIBUK ---
else if ($action == 'get_busy_teknisi') {
    $tgl = $_GET['tanggal'] ?? '';
    $sql = "SELECT teknisi FROM pesta_tasks 
            WHERE (tgl_pasang = '$tgl' OR tgl_bongkar = '$tgl') 
            AND status != 'Selesai'
            GROUP BY teknisi HAVING COUNT(*) >= 2";
    $result = $conn->query($sql);
    $busy_list = [];
    while($row = $result->fetch_assoc()) { $busy_list[] = $row['teknisi']; }
    echo json_encode($busy_list);
}

// --- 3. TEKNISI: GET SEMUA TUGAS ---
else if ($action == 'get_all_tasks') {
    $teknisi = $_GET['teknisi'] ?? '';
    $sql = "SELECT *, 
            CASE 
                WHEN (status = 'Menunggu Pemasangan' AND tgl_pasang < '$today') THEN 1
                WHEN (status = 'Menunggu Pembongkaran' AND tgl_bongkar < '$today') THEN 1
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

// --- 4. TEKNISI: RIWAYAT ---
else if ($action == 'get_history') {
    $teknisi = $_GET['teknisi'] ?? '';
    $sql = "SELECT *, 
            CASE 
                WHEN (status = 'Menunggu Pemasangan' AND tgl_pasang < '$today') THEN 1
                WHEN (status = 'Menunggu Pembongkaran' AND tgl_bongkar < '$today') THEN 1
                ELSE 0 
            END as is_telat
            FROM pesta_tasks WHERE teknisi = '$teknisi' ORDER BY id DESC";
    $result = $conn->query($sql);
    $data = [];
    while($row = $result->fetch_assoc()) { $data[] = $row; }
    echo json_encode($data);
}

// --- 5. UPDATE TUGAS ---
else if ($action == 'complete_task') {
    $id = $_POST['id'] ?? '';
    $curr = $_POST['current_status'] ?? '';
    $img = time() . "_" . $_FILES['foto']['name'];
    if (move_uploaded_file($_FILES['foto']['tmp_name'], "uploads/" . $img)) {
        $status_baru = ($curr == 'Menunggu Pemasangan') ? 'Menunggu Pembongkaran' : 'Selesai';
        $kolom_foto = ($curr == 'Menunggu Pemasangan') ? 'foto_pemasangan' : 'foto_pembongkaran';
        $conn->query("UPDATE pesta_tasks SET status='$status_baru', $kolom_foto='$img' WHERE id=$id");
        echo json_encode(["status" => "success"]);
    }
}

// --- 6. ADMIN ACTIONS ---
else if ($action == 'add_task') {
    $id_pel = $_POST['id_pelanggan']; $nama = $_POST['nama_pelanggan'];
    $alamat = $_POST['alamat']; $daya = $_POST['daya'];
    $tgl_p = $_POST['tgl_pasang']; $tgl_b = $_POST['tgl_bongkar'];
    $teknisi = $_POST['teknisi']; $lat = $_POST['latitude']; $lng = $_POST['longitude'];

    $sql = "INSERT INTO pesta_tasks (id_pelanggan, nama_pelanggan, alamat, daya, tgl_pasang, tgl_bongkar, teknisi, latitude, longitude, status) 
            VALUES ('$id_pel', '$nama', '$alamat', '$daya', '$tgl_p', '$tgl_b', '$teknisi', '$lat', '$lng', 'Menunggu Pemasangan')";
    $conn->query($sql);
    echo json_encode(["status" => "success"]);
}

else if ($action == 'get_admin_stats') {
    $selesai = $conn->query("SELECT COUNT(*) as total FROM pesta_tasks WHERE status = 'Selesai'")->fetch_assoc()['total'];
    $progress = $conn->query("SELECT COUNT(*) as total FROM pesta_tasks WHERE status = 'Menunggu Pembongkaran'")->fetch_assoc()['total'];
    $pending = $conn->query("SELECT COUNT(*) as total FROM pesta_tasks WHERE status = 'Menunggu Pemasangan'")->fetch_assoc()['total'];
    echo json_encode(["selesai" => $selesai ?? 0, "progress" => $progress ?? 0, "pending" => $pending ?? 0]);
}

else if ($action == 'get_stats') {
    $teknisi = $_GET['teknisi']; $m = date('m'); $y = date('Y');
    $sql = "SELECT COUNT(*) as total FROM pesta_tasks WHERE teknisi = '$teknisi' AND status = 'Selesai' AND MONTH(tgl_pasang) = '$m' AND YEAR(tgl_pasang) = '$y'";
    $row = $conn->query($sql)->fetch_assoc();
    echo json_encode(["total_selesai" => $row['total'] ?? 0]);
}
?>