<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/functions.php';
require_once __DIR__ . '/../../config/data.php';

$type = ($_GET['type'] ?? 'transfer') === 'return' ? 'return' : 'transfer';
$id = trim((string) ($_GET['id'] ?? ''));

function render_cargo_block(array $cargoRecords, array $photoGroups): void
{
    if ($cargoRecords === [] && array_filter($photoGroups) === []) {
        return;
    }
    ?>
    <div class="detailActionsBlock">
        <div class="detailSectionHead"><h5><?= icon('truck', 16) ?> Kargo Takibi</h5></div>
        <div class="shipmentInfoGrid">
            <?php foreach ($cargoRecords as $cargo): ?>
                <article class="shipmentCard">
                    <h6><?= ($cargo['yon'] ?? '') === 'donus' ? 'Dönüş Kargosu' : 'Gidiş Kargosu' ?></h6>
                    <dl>
                        <dt>Firma</dt><dd><?= e((string) ($cargo['kargo_firmasi'] ?: 'Belirtilmedi')) ?></dd>
                        <dt>Takip No</dt><dd><?= e((string) ($cargo['takip_no'] ?: 'Belirtilmedi')) ?></dd>
                        <dt>Durum</dt><dd><?= e(ucwords(str_replace('_', ' ', (string) $cargo['durum']))) ?></dd>
                        <dt>Kargoya Verildi</dt><dd><?= e(format_date_tr((string) $cargo['kargoya_verilme_tarihi'], 'd.m.Y H:i')) ?></dd>
                        <?php if (!empty($cargo['tahmini_teslim_tarihi'])): ?><dt>Tahmini Teslim</dt><dd><?= e(format_date_tr($cargo['tahmini_teslim_tarihi'] ?? null)) ?></dd><?php endif; ?>
                        <?php if (!empty($cargo['notlar'])): ?><dt>Not</dt><dd><?= e((string) $cargo['notlar']) ?></dd><?php endif; ?>
                    </dl>
                    <?php if (!empty($cargo['takip_url'])): ?>
                        <a class="btn btnLight btnCompact" href="<?= e((string) $cargo['takip_url']) ?>" target="_blank" rel="noopener noreferrer"><?= icon('link', 14) ?> Kargoyu Takip Et</a>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
        <?php foreach ($photoGroups as $title => $photos): ?>
            <?php if ($photos !== []): ?>
                <div class="detailSectionHead"><h5><?= icon('camera', 15) ?> <?= e($title) ?></h5></div>
                <div class="photoStrip">
                    <?php foreach ($photos as $photo): ?>
                        <a href="dosya-goster.php?id=<?= e((string) $photo['id']) ?>" target="_blank" rel="noopener"><img src="dosya-goster.php?id=<?= e((string) $photo['id']) ?>" alt="Sevk fotoğrafı"></a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
    <?php
}

function cargo_form_fields(string $buttonLabel, bool $includePhoto = true): void
{
    ?>
    <div class="shipmentForm">
        <div class="shipmentHint"><?= icon($includePhoto ? 'camera' : 'truck', 16) ?><span><?= $includePhoto
            ? 'Sevk fotoğrafı zorunludur. Kargo firması, takip numarası ve resmî takip bağlantısı opsiyoneldir.'
            : 'Sevk fotoğrafı admin tarafından onaylandı. Kargo bilgileri opsiyoneldir; isterseniz boş bırakarak sevki başlatabilirsiniz.' ?></span></div>
        <label class="field"><span class="fieldLabel">Kargo Firması</span><input class="input" name="kargo_firmasi" maxlength="20" placeholder="Opsiyonel"></label>
        <label class="field"><span class="fieldLabel">Takip Numarası</span><input class="input" name="takip_no" maxlength="20" placeholder="Opsiyonel"></label>
        <label class="field formFull"><span class="fieldLabel">Takip Bağlantısı</span><input class="input" type="url" name="takip_url" maxlength="100" placeholder="Opsiyonel · https://..."></label>
        <label class="field"><span class="fieldLabel">Tahmini Teslim Tarihi</span><input class="input" type="date" name="tahmini_teslim_tarihi"></label>
        <?php if ($includePhoto): ?>
            <label class="field"><span class="fieldLabel">Sevk Fotoğrafı *</span><input class="input" type="file" name="sevk_fotografi" accept="image/jpeg,image/png,image/webp" required></label>
        <?php endif; ?>
        <label class="field formFull"><span class="fieldLabel">Kargo Notu</span><textarea class="textarea" name="kargo_notu" maxlength="200" rows="2"></textarea></label>
        <button class="btn btnPrimary formFull" type="submit"><?= icon('truck', 15) ?> <?= e($buttonLabel) ?></button>
    </div>
    <?php
}

function transfer_photo_upload_form(array $request): void
{
    $needsCorrection = (string) ($request['sevk_foto_durumu'] ?? '') === 'duzeltme_gerekli';
    ?>
    <form method="post" enctype="multipart/form-data" action="assets/ajax/talep-durum-guncelle.php" class="actionCard shipmentActionCard">
        <?= csrf_field() ?>
        <input type="hidden" name="talep_id" value="<?= e((string) $request['id']) ?>">
        <input type="hidden" name="action" value="upload_photo">
        <div class="shipmentForm">
            <div class="shipmentHint"><?= icon('camera', 16) ?><span><?= $needsCorrection
                ? 'Önceki fotoğraf düzgün bulunmadı. Yeni ve net bir sevk fotoğrafı yükleyin; fotoğraf tekrar admin onayına gidecek.'
                : 'Kargo bilgileri açılmadan önce sevk fotoğrafını admin onayına göndermeniz gerekir.' ?></span></div>
            <?php if ($needsCorrection): ?>
                <div class="detailItem detailFull detailDanger"><span>İstenen Düzeltme</span><b>Fotoğraf düzgün çekilmemiş</b></div>
            <?php endif; ?>
            <label class="field formFull"><span class="fieldLabel">Yeni Sevk Fotoğrafı *</span><input class="input" type="file" name="sevk_fotografi" accept="image/jpeg,image/png,image/webp" required></label>
            <button class="btn btnPrimary formFull" type="submit"><?= icon('camera', 15) ?> Fotoğrafı Onaya Gönder</button>
        </div>
    </form>
    <?php
}

function return_photo_upload_form(array $request): void
{
    $needsCorrection = (string) ($request['sevk_foto_durumu'] ?? '') === 'duzeltme_gerekli';
    ?>
    <form method="post" enctype="multipart/form-data" action="assets/ajax/iade-durum-guncelle.php" class="actionCard shipmentActionCard">
        <?= csrf_field() ?>
        <input type="hidden" name="iade_id" value="<?= e((string) $request['id']) ?>">
        <input type="hidden" name="action" value="upload_photo">
        <div class="shipmentForm">
            <div class="shipmentHint"><?= icon('camera', 16) ?><span><?= $needsCorrection
                ? 'Önceki fotoğraf düzgün bulunmadı. Yeni ve net bir sevk fotoğrafı yükleyin; fotoğraf tekrar admin onayına gidecek.'
                : 'Kargo bilgileri açılmadan önce arıza sevk fotoğrafını admin onayına göndermeniz gerekir.' ?></span></div>
            <?php if ($needsCorrection): ?>
                <div class="detailItem detailFull detailDanger"><span>İstenen Düzeltme</span><b>Fotoğraf düzgün çekilmemiş</b></div>
            <?php endif; ?>
            <label class="field formFull"><span class="fieldLabel">Yeni Sevk Fotoğrafı *</span><input class="input" type="file" name="sevk_fotografi" accept="image/jpeg,image/png,image/webp" required></label>
            <button class="btn btnPrimary formFull" type="submit"><?= icon('camera', 15) ?> Fotoğrafı Onaya Gönder</button>
        </div>
    </form>
    <?php
}

function render_request_history(array $history, string $emptyText = 'Henüz işlem geçmişi bulunmuyor.'): void
{
    ?>
    <div class="detailActionsBlock detailHistoryBlock">
        <div class="detailHistoryHead"><span class="detailHistoryIcon"><?= icon('history', 17) ?></span><div><h5>İşlem Geçmişi</h5><span>Bu talep üzerinde yapılan tüm işlemler</span></div></div>
        <?php if ($history === []): ?>
            <div class="detailEmpty"><?= e($emptyText) ?></div>
        <?php else: ?>
            <div class="detailHistory">
                <?php foreach ($history as $item):
                    $oldStatus = (string) ($item['old_status'] ?? '');
                    $newStatus = (string) ($item['new_status'] ?? '');
                    $tone = match ($newStatus) {
                        'beklemede' => 'warn',
                        'yolda' => 'info',
                        'reddedildi' => 'danger',
                        default => 'ok',
                    };
                ?>
                    <div class="detailHistoryRow">
                        <span class="timelineDot <?= e($tone) ?>"></span>
                        <div class="detailHistoryContent">
                            <div class="detailHistoryTopline"><b><?= e(action_label((string) ($item['action'] ?? ''))) ?></b><time><?= e((string) ($item['date_label'] ?? '')) ?></time></div>
                            <span class="detailHistoryActor"><?= e((string) ($item['actor'] ?? 'Sistem')) ?></span>
                            <?php if ($oldStatus !== '' && $newStatus !== '' && $oldStatus !== $newStatus): ?>
                                <div class="detailHistoryTransition"><span><?= e(status_label($oldStatus)) ?></span><?= icon('chevron', 13) ?><strong><?= e(status_label($newStatus)) ?></strong></div>
                            <?php elseif ($newStatus !== ''): ?>
                                <div class="detailHistoryTransition"><strong><?= e(status_label($newStatus)) ?></strong></div>
                            <?php endif; ?>
                            <?php if (!empty($item['explanation'])): ?><small><?= e((string) $item['explanation']) ?></small><?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php
}

try {
    if ($type === 'return') {
        $return = return_request_detail($currentUser, $id);
        if ($return === null) {
            http_response_code(404);
            echo '<div class="detailError">Arıza talebi bulunamadı veya bu kayda erişim yetkiniz yok.</div>';
            exit;
        }
        $stage = (string) ($return['servis_asamasi'] ?? 'bekliyor');
        ?>
        <div class="detailTopline">
            <div><span class="detailEyebrow">Arıza Talebi</span><h4><?= e((string) $return['iade_no']) ?></h4></div>
            <div class="statusStack"><?= status_badge((string) $return['durum']) ?><?php if ((string) $return['durum'] === 'onaylandi'): ?><?= shipment_photo_status_badge((string) ($return['sevk_foto_durumu'] ?? 'bekleniyor')) ?><?php endif; ?><?php if ((string) $return['durum'] === 'teslim' && $stage !== 'bekliyor'): ?><span class="st stInfo"><?= e(service_status_label($stage)) ?></span><?php endif; ?></div>
        </div>
        <div class="detailGrid">
            <div class="detailItem"><span>İl</span><b><?= e((string) $return['il_adi']) ?></b></div>
            <div class="detailItem"><span>Oluşturan</span><b><?= e((string) $return['olusturan_adi']) ?></b></div>
            <div class="detailItem"><span>Oluşturma Tarihi</span><b><?= e((string) $return['created_label']) ?></b></div>
            <div class="detailItem"><span>Cihaz Sayısı</span><b><?= count($return['devices']) ?></b></div>
            <div class="detailItem detailFull"><span>Genel Açıklama</span><b><?= e((string) ($return['aciklama'] ?: '—')) ?></b></div>
            <?php if (!empty($return['red_sebebi'])): ?><div class="detailItem detailFull detailDanger"><span>Ret Sebebi</span><b><?= e((string) $return['red_sebebi']) ?></b></div><?php endif; ?>
            <?php if ((string) ($return['sevk_foto_red_nedeni'] ?? '') === 'fotograf_duzgun_degil'): ?><div class="detailItem detailFull detailDanger"><span>Fotoğraf Düzeltmesi</span><b>Fotoğraf düzgün çekilmemiş; yeni fotoğraf yüklenmesi gerekiyor.</b></div><?php endif; ?>
        </div>

        <?php if ((string) $return['durum'] === 'teslim' && $stage !== 'bekliyor'): ?>
            <div class="serviceStage"><span>Servis Aşaması</span><b><?= e(service_status_label($stage)) ?></b><?php if (($return['istanbul_received_label'] ?? '—') !== '—'): ?><small>İstanbul teslim: <?= e((string) $return['istanbul_received_label']) ?></small><?php endif; ?></div>
        <?php endif; ?>

        <div class="detailSectionHead"><h5>Cihazlar</h5><a class="btn btnLight btnCompact" href="ariza-tutanagi.php?iade_id=<?= e((string) $return['id']) ?>" target="_blank" rel="noopener"><?= icon('printer', 15) ?> Arıza Tutanakları</a></div>
        <div class="detailDeviceList">
            <?php foreach ($return['devices'] as $device): ?>
                <div class="detailDevice">
                    <div><b><?= e((string) $device['marka_model']) ?></b><span><?= e((string) $device['seri_no']) ?></span></div>
                    <div><span>Personel</span><b><?= e((string) $device['ad_soyad']) ?></b></div>
                    <div><span>Arıza</span><b><?= e((string) $device['ariza_tanimi']) ?></b></div>
                    <?php if ((string) $return['durum'] === 'teslim'): ?>
                        <div><span>Tamir Durumu</span><b><?= e(repair_status_label((string) $device['tamir_durumu'])) ?></b></div>
                        <?php if ((string) $device['tamir_durumu'] === 'tamir_edildi'): ?>
                            <div><span>Servis Sonrası</span><b><?= e(service_after_action_label($device['servis_sonrasi_islem'] ?? 'ile_geri_gonder')) ?></b></div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <?php render_cargo_block($return['cargo'], ['İstanbul Sevk Fotoğrafları' => $return['outbound_photos'], 'Dönüş Sevk Fotoğrafları' => $return['return_photos']]); ?>

        <?php if ($return['can_approve'] || $return['can_reject'] || $return['can_upload_photo'] || $return['can_review_photo'] || $return['can_dispatch'] || $return['can_receive'] || $return['can_return_dispatch'] || $return['can_return_receive'] || $return['can_start_service']): ?>
            <div class="detailActionsBlock decisionPanel">
                <h5><span class="decisionTitleIcon"><?= icon('settings', 17) ?></span> İşlemler</h5>
                <div class="detailActionGrid">
                    <?php if ($return['can_approve']): ?>
                        <form method="post" action="assets/ajax/iade-durum-guncelle.php" class="inlineActionForm actionCard actionApprove"><?= csrf_field() ?><input type="hidden" name="iade_id" value="<?= e((string) $return['id']) ?>"><input type="hidden" name="action" value="approve"><button class="btn btnPrimary" type="submit"><?= icon('check', 15) ?> Onayla</button></form>
                    <?php endif; ?>
                    <?php if ($return['can_upload_photo']): ?>
                        <?php return_photo_upload_form($return); ?>
                    <?php endif; ?>
                    <?php if ($return['can_review_photo']): ?>
                        <form method="post" action="assets/ajax/iade-durum-guncelle.php" class="inlineActionForm actionCard actionApprove"><?= csrf_field() ?><input type="hidden" name="iade_id" value="<?= e((string) $return['id']) ?>"><input type="hidden" name="action" value="approve_photo"><button class="btn btnPrimary" type="submit"><?= icon('check', 15) ?> Fotoğrafı Onayla</button></form>
                        <form method="post" action="assets/ajax/iade-durum-guncelle.php" class="rejectForm actionCard actionReject"><?= csrf_field() ?><input type="hidden" name="iade_id" value="<?= e((string) $return['id']) ?>"><input type="hidden" name="action" value="reject_photo"><select class="select" name="foto_red_nedeni" required><option value="">Ret nedeni seçin</option><option value="fotograf_duzgun_degil">Fotoğraf düzgün çekilmemiş</option><option value="ariza_iptali">Arıza iptali</option></select><button class="btn btnDangerSoft" type="submit"><?= icon('close', 15) ?> Fotoğrafı Reddet</button></form>
                    <?php endif; ?>
                    <?php if ($return['can_dispatch']): ?>
                        <form method="post" action="assets/ajax/iade-durum-guncelle.php" class="actionCard shipmentActionCard"><?= csrf_field() ?><input type="hidden" name="iade_id" value="<?= e((string) $return['id']) ?>"><input type="hidden" name="action" value="dispatch"><?php cargo_form_fields('İstanbul’a Kargoya Ver', false); ?></form>
                    <?php endif; ?>
                    <?php if ($return['can_receive']): ?>
                        <form method="post" action="assets/ajax/iade-durum-guncelle.php" class="inlineActionForm actionCard actionReceive"><?= csrf_field() ?><input type="hidden" name="iade_id" value="<?= e((string) $return['id']) ?>"><input type="hidden" name="action" value="receive"><button class="btn btnPrimary" type="submit"><?= icon('check', 15) ?> İstanbul’da Teslim Al</button></form>
                    <?php endif; ?>
                    <?php if ($return['can_start_service']): ?>
                        <form method="post" action="assets/ajax/iade-durum-guncelle.php" class="inlineActionForm actionCard actionApprove"><?= csrf_field() ?><input type="hidden" name="iade_id" value="<?= e((string) $return['id']) ?>"><input type="hidden" name="action" value="start_service"><button class="btn btnPrimary" type="submit"><?= icon('wrench', 15) ?> Tamir Sürecini Başlat</button></form>
                    <?php endif; ?>
                    <?php if ($return['can_return_dispatch']): ?>
                        <form method="post" enctype="multipart/form-data" action="assets/ajax/iade-durum-guncelle.php" class="actionCard shipmentActionCard"><?= csrf_field() ?><input type="hidden" name="iade_id" value="<?= e((string) $return['id']) ?>"><input type="hidden" name="action" value="return_dispatch"><?php cargo_form_fields('İle Geri Gönder'); ?></form>
                    <?php endif; ?>
                    <?php if ($return['can_return_receive']): ?>
                        <form method="post" action="assets/ajax/iade-durum-guncelle.php" class="inlineActionForm actionCard actionReceive"><?= csrf_field() ?><input type="hidden" name="iade_id" value="<?= e((string) $return['id']) ?>"><input type="hidden" name="action" value="return_receive"><button class="btn btnPrimary" type="submit"><?= icon('check', 15) ?> Geri Gelen Cihazları Teslim Aldım</button></form>
                    <?php endif; ?>
                    <?php if ($return['can_reject']): ?>
                        <form method="post" action="assets/ajax/iade-durum-guncelle.php" class="rejectForm actionCard actionReject"><?= csrf_field() ?><input type="hidden" name="iade_id" value="<?= e((string) $return['id']) ?>"><input type="hidden" name="action" value="reject"><input class="input" name="red_sebebi" maxlength="200" placeholder="Ret sebebini yazın" required><button class="btn btnDangerSoft" type="submit"><?= icon('close', 15) ?> Reddet</button></form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ((string) $return['durum'] === 'teslim' && in_array($stage, ['teslim_alindi','tamirde','islemler_tamamlandi','geri_yolda','tamamlandi'], true)): ?>
            <div class="detailActionsBlock">
                <div class="detailSectionHead"><h5><?= icon('wrench', 16) ?> Cihaz Tamir Süreci</h5></div>
                <div class="repairList">
                    <?php foreach ($return['devices'] as $device): ?>
                        <?php $repairStatusValue = (string) ($device['tamir_durumu'] ?? 'inceleme_bekliyor'); ?>
                        <article class="repairCard">
                            <div class="repairCardHead"><div><b><?= e((string) $device['marka_model']) ?></b><span><?= e((string) $device['seri_no']) ?></span></div><span class="st <?= in_array((string) $device['tamir_durumu'], ['tamir_edildi','tamir_edilemedi'], true) ? 'stOk' : 'stInfo' ?>"><?= e(repair_status_label((string) $device['tamir_durumu'])) ?></span></div>
                            <?php if ($return['can_update_repair']): ?>
                                <form method="post" action="assets/ajax/cihaz-tamir-guncelle.php" class="repairForm">
                                    <?= csrf_field() ?><input type="hidden" name="cihaz_id" value="<?= e((string) $device['id']) ?>"><input type="hidden" name="iade_id" value="<?= e((string) $return['id']) ?>">
                                    <label class="field"><span class="fieldLabel">Durum *</span><select class="select" name="durum" required data-repair-status><?php foreach (['inceleme_bekliyor','inceleniyor','parca_bekliyor','tamir_edildi','tamir_edilemedi'] as $repairStatus): ?><option value="<?= $repairStatus ?>" <?= $repairStatusValue === $repairStatus ? 'selected' : '' ?>><?= e(repair_status_label($repairStatus)) ?></option><?php endforeach; ?></select></label>
                                    <label class="field"><span class="fieldLabel">Servis Sonrası İşlem</span><select class="select" name="servis_sonrasi_islem" data-service-after <?= $repairStatusValue === 'tamir_edildi' ? '' : 'disabled' ?>><option value="ile_geri_gonder" <?= (string) ($device['servis_sonrasi_islem'] ?? 'ile_geri_gonder') === 'ile_geri_gonder' ? 'selected' : '' ?>>İle Geri Gönderilecek</option><option value="istanbul_stok" <?= (string) ($device['servis_sonrasi_islem'] ?? '') === 'istanbul_stok' ? 'selected' : '' ?>>İstanbul Stoğa Alınacak</option></select><small>Durum “Tamir Edildi” seçilince aktif olur.</small></label>
                                    <label class="field"><span class="fieldLabel">Değişen Parçalar</span><input class="input" name="degisen_parcalar" maxlength="50" value="<?= e((string) ($device['degisen_parcalar'] ?? '')) ?>"></label>
                                    <label class="field formFull"><span class="fieldLabel">Stok Notu</span><input class="input" name="stok_notu" maxlength="200" value="<?= e((string) ($device['stok_notu'] ?? '')) ?>" placeholder="İstanbul stoğa alınacaksa kısa not" data-stock-note <?= ($repairStatusValue === 'tamir_edildi' && (string) ($device['servis_sonrasi_islem'] ?? '') === 'istanbul_stok') ? '' : 'disabled' ?>></label>
                                    <label class="field formFull"><span class="fieldLabel">Arıza Tespiti</span><textarea class="textarea" name="ariza_tespiti" maxlength="50" rows="2"><?= e((string) ($device['ariza_tespiti'] ?? '')) ?></textarea></label>
                                    <label class="field formFull"><span class="fieldLabel">Yapılan İşlem</span><textarea class="textarea" name="yapilan_islem" maxlength="100" rows="2"><?= e((string) ($device['yapilan_islem'] ?? '')) ?></textarea></label>
                                    <label class="field formFull"><span class="fieldLabel">Teknisyen Notu</span><textarea class="textarea" name="teknisyen_notu" maxlength="100" rows="2"><?= e((string) ($device['teknisyen_notu'] ?? '')) ?></textarea></label>
                                    <div class="formFull"><button class="btn btnPrimary" type="submit"><?= icon('save', 14) ?> Tamir Kaydını Güncelle</button></div>
                                </form>
                            <?php else: ?>
                                <div class="repairSummary"><div><span>Arıza Tespiti</span><b><?= e((string) ($device['ariza_tespiti'] ?: '—')) ?></b></div><div><span>Yapılan İşlem</span><b><?= e((string) ($device['yapilan_islem'] ?: '—')) ?></b></div><div><span>Değişen Parçalar</span><b><?= e((string) ($device['degisen_parcalar'] ?: '—')) ?></b></div><?php if ((string) $device['tamir_durumu'] === 'tamir_edildi'): ?><div><span>Servis Sonrası</span><b><?= e(service_after_action_label($device['servis_sonrasi_islem'] ?? 'ile_geri_gonder')) ?></b></div><?php endif; ?><div><span>Teknisyen</span><b><?= e((string) ($device['teknisyen_adi'] ?: '—')) ?></b></div></div>
                            <?php endif; ?>
                            <?php if (in_array((string) $device['tamir_durumu'], ['tamir_edildi','tamir_edilemedi'], true)): ?><div style="padding:0 13px 13px"><a class="btn btnLight btnCompact" href="servis-sonuc-formu.php?cihaz_id=<?= e((string) $device['id']) ?>" target="_blank" rel="noopener"><?= icon('printer', 14) ?> Servis Sonuç Formu</a></div><?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php render_request_history($return['history']); ?>
        <?php
        exit;
    }

    $request = transfer_request_detail($currentUser, $id);
    if ($request === null) {
        http_response_code(404);
        echo '<div class="detailError">Transfer talebi bulunamadı veya bu kayda erişim yetkiniz yok.</div>';
        exit;
    }
    $ownerCities = $request['can_approve'] ? db_all('SELECT id, ad FROM public.iller ORDER BY ad') : [];
    ?>
    <div class="detailTopline"><div><span class="detailEyebrow">Transfer Talebi</span><h4><?= e((string) $request['no']) ?></h4></div><div><?= status_badge((string) $request['status']) ?><?php if ((string) $request['status'] === 'onaylandi'): ?><?= shipment_photo_status_badge((string) ($request['sevk_foto_durumu'] ?? 'bekleniyor')) ?><?php endif; ?></div></div>
    <div class="detailGrid">
        <div class="detailItem"><span>Talep Eden İl</span><b><?= e((string) $request['request_city']) ?></b></div><div class="detailItem"><span>Sahip İl</span><b><?= e((string) $request['owner_city']) ?></b></div><div class="detailItem"><span>Talep Eden</span><b><?= e((string) $request['person']) ?></b></div><div class="detailItem"><span>Oluşturma Tarihi</span><b><?= e((string) $request['created_label']) ?></b></div><div class="detailItem"><span>Malzeme</span><b><?= e((string) $request['material']) ?></b></div><div class="detailItem"><span>Adet</span><b><?= (int) $request['quantity'] ?></b></div><div class="detailItem detailFull"><span>Talep Sebebi</span><b><?= e((string) $request['reason']) ?></b></div><?php if (!empty($request['rejection_reason'])): ?><div class="detailItem detailFull detailDanger"><span>Ret Sebebi</span><b><?= e((string) $request['rejection_reason']) ?></b></div><?php endif; ?><?php if ((string) ($request['sevk_foto_red_nedeni'] ?? '') === 'fotograf_duzgun_degil'): ?><div class="detailItem detailFull detailDanger"><span>Fotoğraf Düzeltmesi</span><b>Fotoğraf düzgün çekilmemiş; yeni fotoğraf yüklenmesi gerekiyor.</b></div><?php endif; ?>
    </div>

    <?php render_cargo_block($request['cargo'], ['Sevk Fotoğrafları' => $request['photos']]); ?>

    <?php if ($request['can_approve'] || $request['can_reject'] || $request['can_upload_photo'] || $request['can_review_photo'] || $request['can_dispatch'] || $request['can_receive']): ?>
        <div class="detailActionsBlock decisionPanel"><h5><span class="decisionTitleIcon"><?= icon('settings', 17) ?></span> İşlemler</h5><div class="detailActionGrid">
            <?php if ($request['can_approve']): ?><form method="post" action="assets/ajax/talep-durum-guncelle.php" class="approveForm actionCard actionApprove"><?= csrf_field() ?><input type="hidden" name="talep_id" value="<?= e((string) $request['id']) ?>"><input type="hidden" name="action" value="approve"><select class="select" name="sahip_il_id" required><option value="">Sahip il seçin</option><?php foreach ($ownerCities as $city): ?><option value="<?= (int) $city['id'] ?>"><?= e((string) $city['ad']) ?></option><?php endforeach; ?></select><button class="btn btnPrimary" type="submit"><?= icon('check', 15) ?> Onayla</button></form><?php endif; ?>
            <?php if ($request['can_upload_photo']): ?><?php transfer_photo_upload_form($request); ?><?php endif; ?>
            <?php if ($request['can_review_photo']): ?>
                <form method="post" action="assets/ajax/talep-durum-guncelle.php" class="inlineActionForm actionCard actionApprove"><?= csrf_field() ?><input type="hidden" name="talep_id" value="<?= e((string) $request['id']) ?>"><input type="hidden" name="action" value="approve_photo"><button class="btn btnPrimary" type="submit"><?= icon('check', 15) ?> Fotoğrafı Onayla</button></form>
                <form method="post" action="assets/ajax/talep-durum-guncelle.php" class="rejectForm actionCard actionReject"><?= csrf_field() ?><input type="hidden" name="talep_id" value="<?= e((string) $request['id']) ?>"><input type="hidden" name="action" value="reject_photo"><select class="select" name="foto_red_nedeni" required><option value="">Ret nedeni seçin</option><option value="fotograf_duzgun_degil">Fotoğraf düzgün çekilmemiş</option><option value="transfer_iptali">Transfer iptali</option></select><button class="btn btnDangerSoft" type="submit"><?= icon('close', 15) ?> Fotoğrafı Reddet</button></form>
            <?php endif; ?>
            <?php if ($request['can_dispatch']): ?><form method="post" action="assets/ajax/talep-durum-guncelle.php" class="actionCard shipmentActionCard"><?= csrf_field() ?><input type="hidden" name="talep_id" value="<?= e((string) $request['id']) ?>"><input type="hidden" name="action" value="dispatch"><?php cargo_form_fields('Yola Çıkar', false); ?></form><?php endif; ?>
            <?php if ($request['can_receive']): ?><form method="post" action="assets/ajax/talep-durum-guncelle.php" class="inlineActionForm actionCard actionReceive"><?= csrf_field() ?><input type="hidden" name="talep_id" value="<?= e((string) $request['id']) ?>"><input type="hidden" name="action" value="receive"><button class="btn btnPrimary" type="submit"><?= icon('check', 15) ?> Teslim Al</button></form><?php endif; ?>
            <?php if ($request['can_reject']): ?><form method="post" action="assets/ajax/talep-durum-guncelle.php" class="rejectForm actionCard actionReject"><?= csrf_field() ?><input type="hidden" name="talep_id" value="<?= e((string) $request['id']) ?>"><input type="hidden" name="action" value="reject"><input class="input" name="red_sebebi" maxlength="200" placeholder="Ret sebebini yazın" required><button class="btn btnDangerSoft" type="submit"><?= icon('close', 15) ?> Reddet</button></form><?php endif; ?>
        </div></div>
    <?php endif; ?>

    <?php render_request_history($request['history']); ?>
    <?php
} catch (Throwable $exception) {
    http_response_code(500);
    echo '<div class="detailError">' . e(app_user_error_message($exception)) . '</div>';
}
