<?php
$pdo = db();
$lid = active_lembaga_id();
$jenjangList = $pdo->query("SELECT * FROM jenjang WHERE lembaga_id=$lid")->fetchAll();
$kelasList = $pdo->query("SELECT * FROM kelas WHERE lembaga_id=$lid ORDER BY tingkat, nama_kelas")->fetchAll();
?>
<div class="page-header">
    <div>
        <h1>Ekspor Data Peserta Didik</h1>
        <p>Unduh seluruh data siswa lengkap dengan orang tua, riwayat pendidikan, dan kolom dinamis ke format Excel (`.xlsx`) atau `.csv`.</p>
    </div>
</div>

<div class="card">
    <div class="card-header"><div class="card-title"><i class="fa-solid fa-filter"></i> Filter Data Ekspor</div></div>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px;margin-bottom:16px;">
        <div class="form-group"><label>Jenjang</label><select id="exJenjang"><option value="">Semua Jenjang</option><?php foreach($jenjangList as $j): ?><option value="<?= $j['id'] ?>"><?= e($j['nama_jenjang']) ?></option><?php endforeach; ?></select></div>
        <div class="form-group"><label>Kelas</label><select id="exKelas"><option value="">Semua Kelas</option><?php foreach($kelasList as $k): ?><option value="<?= $k['id'] ?>"><?= e($k['nama_kelas']) ?></option><?php endforeach; ?></select></div>
        <div class="form-group"><label>Tahun Masuk</label><input type="text" id="exTahun" placeholder="Contoh: 2026"></div>
        <div class="form-group"><label>Status Siswa</label><select id="exStatus"><option value="">Semua Status</option><option>Aktif</option><option>Lulus</option><option>Mutasi Keluar</option><option>Tidak Aktif</option></select></div>
    </div>

    <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <button type="button" class="btn btn-success" onclick="exportData('xlsx')"><i class="fa-solid fa-file-excel"></i> Ekspor ke Excel (.xlsx)</button>
        <button type="button" class="btn btn-outline" onclick="exportData('csv')"><i class="fa-solid fa-file-csv"></i> Ekspor ke CSV (.csv)</button>
    </div>

    <div id="exportAlert" style="margin-top:16px;"></div>
</div>

<script>
function ensureExportXLSX() {
    return new Promise((resolve, reject) => {
        if (typeof XLSX !== 'undefined') return resolve();
        const s = document.createElement('script');
        s.src = 'https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js';
        s.onload = () => typeof XLSX !== 'undefined' ? resolve() : reject(new Error('Gagal memuat library Excel.'));
        s.onerror = () => reject(new Error('Library Excel tidak dapat dimuat (cek koneksi internet). Gunakan tombol Ekspor ke CSV.'));
        document.head.appendChild(s);
    });
}

async function exportData(format) {
    const alertBox = document.getElementById('exportAlert');
    alertBox.innerHTML = `<div class="alert alert-success"><i class="fa-solid fa-spinner fa-spin"></i> Mengambil data dari database...</div>`;
    if (typeof setLoading === 'function') setLoading(true);

    try {
        const params = new URLSearchParams({
            action: 'export_students',
            jenjang_id: document.getElementById('exJenjang').value,
            kelas_id: document.getElementById('exKelas').value,
            tahun_masuk: document.getElementById('exTahun').value,
            status: document.getElementById('exStatus').value
        });
        const res = await fetch('api.php?' + params.toString());
        const rawText = await res.text();
        let json;
        try {
            json = JSON.parse(rawText);
        } catch (e) {
            throw new Error('Respons server tidak valid: ' + rawText.slice(0, 200));
        }

        if (!res.ok || !json.ok) throw new Error(json.message || 'Gagal mengekspor data.');
        if (!json.data || !json.data.length) {
            alertBox.innerHTML = `<div class="alert alert-danger">Tidak ada data peserta didik yang sesuai filter tersebut.</div>`;
            return;
        }

        const filenameBase = 'Ekspor_Buku_Induk_' + new Date().toISOString().slice(0, 10);

        if (format === 'csv') {
            const keys = Object.keys(json.data[0]);
            const esc = v => '"' + String(v ?? '').replace(/"/g, '""') + '"';
            const csvLines = [keys.map(esc).join(',')];
            json.data.forEach(row => csvLines.push(keys.map(k => esc(row[k])).join(',')));
            const blob = new Blob(["\uFEFF" + csvLines.join('\n')], { type: 'text/csv;charset=utf-8;' });
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = filenameBase + '.csv';
            a.click();
        } else {
            await ensureExportXLSX();
            const wb = XLSX.utils.book_new();
            const ws = XLSX.utils.json_to_sheet(json.data);

            // Paksa kolom angka panjang berawalan nol sebagai Teks
            const textCols = ['nis', 'nisn', 'nik', 'no_kk', 'nik_ayah', 'nik_ibu'];
            const keys = Object.keys(json.data[0]);
            keys.forEach((k, cIdx) => {
                if (textCols.includes(k)) {
                    const col = XLSX.utils.encode_col(cIdx);
                    for (let r = 2; r <= json.data.length + 1; r++) {
                        const ref = col + r;
                        if (ws[ref]) { ws[ref].t = 's'; ws[ref].z = '@'; }
                    }
                }
            });

            XLSX.utils.book_append_sheet(wb, ws, 'Data_Buku_Induk');
            XLSX.writeFile(wb, filenameBase + '.xlsx');
        }

        alertBox.innerHTML = `<div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> Berhasil mengekspor <strong>${json.data.length}</strong> data peserta didik!</div>`;
        if (typeof showToast === 'function') showToast('Ekspor berhasil diunduh!');
    } catch (e) {
        alertBox.innerHTML = `<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> ${e.message}</div>`;
        if (typeof showToast === 'function') showToast(e.message, 'error');
    } finally {
        if (typeof setLoading === 'function') setLoading(false);
    }
}
</script>