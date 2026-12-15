<?php
/* ============================================================
 * PORTAL SEKOLAH - admin/_footer.php (identik di semua aplikasi)
 * Penutup layout halaman admin: tutup <main>, footer kecil,
 * ikon lucide, lalu tutup body/html.
 * ============================================================ */
?>
  </main>

  <footer class="px-6 py-4 border-t border-slate-200">
    <p class="text-[10px] text-slate-400 font-medium text-center">
      <?php $identFoot = identitas_sekolah(); ?>
      <?php echo htmlspecialchars($identFoot['nama_sekolah']); ?> &bull; <?php echo htmlspecialchars($APP['nama']); ?> &bull; Satu database db_sarpras
    </p>
  </footer>
</div>

<script>
if (window.lucide) { lucide.createIcons(); }
</script>
</body>
</html>
