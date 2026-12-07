-- SIGATRA: menu permission Persetujuan Profil. Jalankan sekali di sigatra_v2_db.
-- Tidak mengubah permission menu lain atau menghapus data.
START TRANSACTION;
INSERT INTO menus (kode_menu,nama_menu,grup_menu,urutan)
SELECT 'persetujuan_profil','Persetujuan Profil','Pengaturan',99
WHERE NOT EXISTS (SELECT 1 FROM menus WHERE kode_menu='persetujuan_profil');
-- Default: Sekjur dan Kajur dapat meninjau semua pengajuan selain milik sendiri.
INSERT INTO role_permissions (id_role,id_menu,boleh_lihat,boleh_tambah,boleh_edit,boleh_hapus,boleh_export,boleh_approve)
SELECT r.id_role,m.id_menu,IF(r.id_role IN (2,3),1,0),0,0,0,0,IF(r.id_role IN (2,3),1,0)
FROM roles r CROSS JOIN menus m
WHERE m.kode_menu='persetujuan_profil' AND NOT EXISTS
(SELECT 1 FROM role_permissions p WHERE p.id_role=r.id_role AND p.id_menu=m.id_menu);
COMMIT;
