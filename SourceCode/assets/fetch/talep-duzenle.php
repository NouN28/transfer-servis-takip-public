<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/session.php';
require_once __DIR__ . '/../../config/functions.php';
require_once __DIR__ . '/../../config/data.php';

$type = ($_GET['type'] ?? 'transfer') === 'return' ? 'return' : 'transfer';
$id = trim((string) ($_GET['id'] ?? ''));

try {
    $cities = available_cities_for_user($currentUser);
    if ($type === 'return') {
        $return = return_request_detail($currentUser, $id);
        if ($return === null || !$return['can_edit']) {
            http_response_code(403);
            echo '<div class="detailError">Bu arıza talebini düzenleme yetkiniz bulunmuyor.</div>';
            exit;
        }
        ?>
        <form method="post" action="assets/ajax/iade-duzenle.php" class="editRequestForm" data-edit-return-form>
            <?= csrf_field() ?>
            <input type="hidden" name="iade_id" value="<?= e((string) $return['id']) ?>">
            <div class="editIntro"><b><?= e((string) $return['iade_no']) ?></b><span>Talep numarası, oluşturan kullanıcı ve oluşturulma tarihi değiştirilemez.</span></div>
            <div class="formGrid">
                <label class="field"><span class="fieldLabel">İl *</span><select class="select" name="il_id" required><?php foreach ($cities as $city): ?><option value="<?= (int) $city['id'] ?>" <?= (int) $return['il_id'] === (int) $city['id'] ? 'selected' : '' ?>><?= e((string) $city['ad']) ?></option><?php endforeach; ?></select></label>
                <label class="field"><span class="fieldLabel">Genel Açıklama</span><input class="input" name="aciklama" maxlength="300" value="<?= e((string) ($return['aciklama'] ?? '')) ?>"></label>
            </div>
            <div class="editDeviceToolbar">
                <div><b>Cihazlar</b><span>Yeni cihaz ekleyebilir veya mevcut cihazları çıkarabilirsiniz. En az bir cihaz kalmalıdır.</span></div>
                <button class="btn btnLight btnCompact" type="button" data-edit-device-add><?= icon('plus', 15) ?> Yeni Cihaz Ekle</button>
            </div>
            <div class="editDeviceList" data-edit-device-list>
                <?php foreach ($return['devices'] as $index => $device): ?>
                    <section class="editDeviceCard" data-edit-device-card>
                        <div class="editDeviceHead"><div><b>Cihaz <span data-edit-device-number><?= $index + 1 ?></span></b><span data-edit-device-subtitle><?= e((string) $device['marka_model']) ?></span></div><button class="btn btnDangerSoft btnCompact" type="button" data-edit-device-remove><?= icon('close', 14) ?> Cihazı Çıkar</button></div>
                        <div class="formGrid">
                            <label class="field"><span class="fieldLabel">Ad Soyad *</span><input class="input" name="cihazlar[<?= $index ?>][ad_soyad]" maxlength="50" value="<?= e((string) $device['ad_soyad']) ?>" required></label>
                            <label class="field"><span class="fieldLabel">Sicil No *</span><input class="input" name="cihazlar[<?= $index ?>][sicil_no]" maxlength="20" value="<?= e((string) $device['sicil_no']) ?>" required></label>
                            <label class="field"><span class="fieldLabel">Departman *</span><input class="input" name="cihazlar[<?= $index ?>][departman]" maxlength="30" value="<?= e((string) $device['departman']) ?>" required></label>
                            <label class="field"><span class="fieldLabel">Talep Tarihi</span><input class="input" type="date" name="cihazlar[<?= $index ?>][tarih]" value="<?= e((string) $device['tarih']) ?>" readonly required></label>
                            <label class="field"><span class="fieldLabel">Marka / Model *</span><input class="input" name="cihazlar[<?= $index ?>][marka_model]" maxlength="50" value="<?= e((string) $device['marka_model']) ?>" required></label>
                            <label class="field"><span class="fieldLabel">Seri No *</span><input class="input" name="cihazlar[<?= $index ?>][seri_no]" maxlength="20" value="<?= e((string) $device['seri_no']) ?>" required></label>
                            <label class="field"><span class="fieldLabel">Arıza Tespit Tarihi *</span><input class="input" type="date" name="cihazlar[<?= $index ?>][ariza_tespit_tarihi]" max="<?= date('Y-m-d') ?>" value="<?= e((string) $device['ariza_tespit_tarihi']) ?>" required></label>
                            <label class="field"><span class="fieldLabel">Arıza Tanımı *</span><input class="input" name="cihazlar[<?= $index ?>][ariza_tanimi]" maxlength="50" value="<?= e((string) $device['ariza_tanimi']) ?>" required></label>
                            <label class="field formFull"><span class="fieldLabel">Açıklama</span><textarea class="textarea" name="cihazlar[<?= $index ?>][aciklama]" maxlength="300" rows="2"><?= e((string) ($device['aciklama'] ?? '')) ?></textarea></label>
                        </div>
                    </section>
                <?php endforeach; ?>
            </div>
            <div class="modalActions editActions"><button class="btn btnDefault" type="button" data-modal-close>Vazgeç</button><button class="btn btnPrimary" type="submit"><?= icon('save', 15) ?> Değişiklikleri Kaydet</button></div>
        </form>
        <?php
        exit;
    }

    $request = transfer_request_detail($currentUser, $id);
    if ($request === null || !$request['can_edit']) {
        http_response_code(403);
        echo '<div class="detailError">Bu transfer talebini düzenleme yetkiniz bulunmuyor.</div>';
        exit;
    }
    ?>
    <form method="post" action="assets/ajax/talep-duzenle.php" class="editRequestForm">
        <?= csrf_field() ?>
        <input type="hidden" name="talep_id" value="<?= e((string) $request['id']) ?>">
        <div class="editIntro"><b><?= e((string) $request['no']) ?></b><span>Durum, talep numarası ve oluşturan kullanıcı değiştirilmez.</span></div>
        <div class="formGrid">
            <label class="field"><span class="fieldLabel">Talep Eden İl *</span><select class="select" name="talep_eden_il_id" required><?php foreach ($cities as $city): ?><option value="<?= (int) $city['id'] ?>" <?= (int) $request['talep_eden_il_id'] === (int) $city['id'] ? 'selected' : '' ?>><?= e((string) $city['ad']) ?></option><?php endforeach; ?></select></label>
            <?php if (user_is_admin($currentUser)): ?>
                <?php $allCities = db_all('SELECT id, ad FROM public.iller ORDER BY ad'); ?>
                <label class="field"><span class="fieldLabel">Gönderecek İl</span><select class="select" name="sahip_il_id"><option value="">Atanmadı</option><?php foreach ($allCities as $city): ?><option value="<?= (int) $city['id'] ?>" <?= (int) ($request['sahip_il_id'] ?? 0) === (int) $city['id'] ? 'selected' : '' ?>><?= e((string) $city['ad']) ?></option><?php endforeach; ?></select></label>
            <?php endif; ?>
            <label class="field"><span class="fieldLabel">Malzeme *</span><input class="input" name="malzeme" maxlength="50" value="<?= e((string) $request['material']) ?>" required></label>
            <label class="field"><span class="fieldLabel">Adet *</span><input class="input" type="number" name="adet" min="1" max="100000" value="<?= (int) $request['quantity'] ?>" required></label>
            <label class="field formFull"><span class="fieldLabel">Talep Sebebi *</span><textarea class="textarea" name="sebep" maxlength="200" rows="5" required><?= e((string) $request['reason']) ?></textarea></label>
        </div>
        <div class="modalActions editActions"><button class="btn btnDefault" type="button" data-modal-close>Vazgeç</button><button class="btn btnPrimary" type="submit"><?= icon('save', 15) ?> Değişiklikleri Kaydet</button></div>
    </form>
    <?php
} catch (Throwable $exception) {
    http_response_code(500);
    echo '<div class="detailError">' . e(app_user_error_message($exception)) . '</div>';
}
