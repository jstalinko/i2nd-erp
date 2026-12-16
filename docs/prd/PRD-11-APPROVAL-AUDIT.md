# PRD-11 --- Approval Workflow & Audit Trail

## Tujuan

Menyediakan approval configurable dan histori audit untuk transaksi
sensitif.

## Tabel

### approval_policies

`id, company_id FK, code, document_type, branch_id nullable FK, threshold_amount nullable, is_active, configuration JSONB`

### approval_requests

`id, company_id FK, branch_id nullable FK, document_type, document_id, requested_by FK, status, submitted_at, completed_at nullable`

### approval_steps

`id, approval_request_id FK, sequence, approver_role_id nullable FK, approver_user_id nullable FK, status, acted_by nullable FK, acted_at nullable, notes nullable`

### approval_histories

`id, approval_request_id FK, user_id FK, action, notes nullable, metadata JSONB, created_at`

### audit_logs

`id, company_id FK, branch_id nullable FK, user_id nullable FK, action, subject_type, subject_id, old_values JSONB nullable, new_values JSONB nullable, ip_address nullable, user_agent nullable, created_at`

## Requirement

-   Policy dapat dikonfigurasi per jenis dokumen, cabang, dan threshold.
-   Multi-level approval.
-   Maker-checker separation untuk aksi yang ditentukan.
-   Approver hanya dapat menyetujui step yang menjadi kewenangannya.
-   Rejected request harus memiliki alasan.
-   Approval tidak otomatis mem-posting dokumen kecuali workflow
    eksplisit mengizinkan langkah posting terpisah.
-   Audit log append-only.
-   Audit event untuk login penting, perubahan master sensitif, diskon,
    retur, adjustment, transfer, approval, posting, reversal, perubahan
    role.
-   Jangan menyimpan password, token, atau data rahasia di audit log.
-   Audit log dapat difilter berdasarkan user, cabang, modul, tanggal,
    dokumen.

## Acceptance criteria

1.  Admin dapat mengatur policy approval.
2.  Request berjalan sesuai urutan step.
3.  User tidak dapat approve request yang tidak menjadi haknya.
4.  Maker-checker diterapkan sesuai konfigurasi.
5.  Rejected request menyimpan alasan.
6.  Setiap aksi sensitif menghasilkan audit event.
7.  Pengguna biasa tidak dapat mengubah/menghapus audit log.
