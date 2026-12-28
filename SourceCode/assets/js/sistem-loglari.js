(() => {
  const modal = document.getElementById('log-detail');
  if (!modal) return;

  const parseValue = (raw) => {
    if (!raw) return null;
    try { return JSON.parse(raw); } catch (_) { return raw; }
  };

  const labels = {
    talep: 'Talep', cihazlar: 'Cihazlar', gonderilen_veri: 'Gönderilen Veri',
    id: 'Kayıt Kimliği', talep_no: 'Talep No', iade_no: 'Arıza No',
    talep_eden_id: 'Talep Eden Kullanıcı', talep_eden_il_id: 'Talep Eden İl',
    sahip_il_id: 'Gönderen İl', il_id: 'İl', olusturan_id: 'Oluşturan Kullanıcı',
    malzeme: 'Malzeme', adet: 'Adet', sebep: 'Talep Sebebi', aciklama: 'Açıklama',
    durum: 'Durum', red_sebebi: 'Ret Sebebi', servis_asamasi: 'Servis Aşaması',
    sevk_foto_durumu: 'Sevk Fotoğrafı Durumu', sevk_foto_red_nedeni: 'Fotoğraf Ret Nedeni',
    sevk_foto_onaylayan_id: 'Fotoğrafı Değerlendiren', sevk_foto_onay_tarihi: 'Fotoğraf Değerlendirme Tarihi',
    istanbul_teslim_tarihi: 'İstanbul Teslim Tarihi', tamamlanma_tarihi: 'Tamamlanma Tarihi',
    teslim_tarihi: 'Teslim Tarihi', rol: 'Rol', aktif: 'Aktiflik', ad_soyad: 'Ad Soyad',
    eposta: 'E-posta', iller: 'Sorumlu İller', kargo: 'Kargo Bilgileri',
    kargo_firmasi: 'Kargo Firması', takip_no: 'Takip Numarası', takip_url: 'Takip Bağlantısı',
    tahmini_teslim_tarihi: 'Tahmini Teslim Tarihi', notlar: 'Kargo Notu', kargo_notu: 'Kargo Notu',
    foto_yuklendi: 'Fotoğraf Yüklendi', action: 'İşlem', sira: 'Sıra', sicil_no: 'Sicil No',
    departman: 'Departman', tarih: 'Talep Tarihi', marka_model: 'Marka / Model', seri_no: 'Seri No',
    ariza_tespit_tarihi: 'Arıza Tespit Tarihi', ariza_tanimi: 'Arıza Tanımı',
    ariza_tespiti: 'Arıza Tespiti', yapilan_islem: 'Yapılan İşlem', degisen_parcalar: 'Değişen Parçalar',
    teknisyen_notu: 'Teknisyen Notu', eski_durum: 'Eski Durum', yeni_durum: 'Yeni Durum'
  };

  const optionLabels = {
    beklemede: 'Onay Bekliyor', onaylandi: 'Onaylandı', reddedildi: 'Reddedildi',
    yolda: 'Yolda', teslim: 'Teslim Edildi', bekleniyor: 'Fotoğraf Bekleniyor',
    onay_bekliyor: 'Fotoğraf Onayı Bekliyor', duzeltme_gerekli: 'Fotoğraf Yenilenmeli',
    iptal: 'İptal Edildi', fotograf_duzgun_degil: 'Fotoğraf düzgün çekilmemiş',
    transfer_iptali: 'Transfer iptali', ariza_iptali: 'Arıza iptali',
    admin: 'Sistem Yöneticisi', il_sorumlusu: 'İl Sorumlusu',
    true: 'Evet', false: 'Hayır'
  };

  const humanLabel = (key) => {
    const rowMatch = String(key).match(/^kayit_(\d+)$/);
    if (rowMatch) return `${rowMatch[1]}. kayıt`;
    if (/^\d+$/.test(String(key))) return `${Number(key) + 1}. kayıt`;
    return labels[key] || String(key)
      .replace(/_/g, ' ')
      .replace(/\b\w/g, (letter) => letter.toLocaleUpperCase('tr-TR'));
  };

  const stable = (value) => {
    if (value === null || value === undefined || value === '') return '';
    if (typeof value === 'boolean') return value ? 'true' : 'false';
    if (typeof value === 'number') return String(value);
    if (typeof value === 'string') return value.trim();
    if (Array.isArray(value)) return value.map(stable);
    if (value && typeof value === 'object') {
      return Object.keys(value).sort().reduce((out, key) => {
        out[key] = stable(value[key]);
        return out;
      }, {});
    }
    return value;
  };

  const same = (a, b) => JSON.stringify(stable(a)) === JSON.stringify(stable(b));

  const changedRows = (oldValue, newValue, path = []) => {
    const oldArray = Array.isArray(oldValue);
    const newArray = Array.isArray(newValue);
    if (oldArray && newArray) {
      const length = Math.max(oldValue.length, newValue.length);
      return Array.from({ length }, (_, index) =>
        changedRows(oldValue[index], newValue[index], [...path, `kayit_${index + 1}`])
      ).flat();
    }

    const oldObject = oldValue && typeof oldValue === 'object' && !oldArray;
    const newObject = newValue && typeof newValue === 'object' && !newArray;

    if (oldObject && newObject) {
      const comparableOld = { ...oldValue };
      if (!Object.prototype.hasOwnProperty.call(comparableOld, 'durum')
          && Object.prototype.hasOwnProperty.call(comparableOld, 'eski_durum')
          && Object.prototype.hasOwnProperty.call(newValue, 'durum')) {
        comparableOld.durum = comparableOld.eski_durum;
      }

      // Yeni taraf çoğu logda yalnızca düzenlenen alanları içerir. Eski taraftaki
      // teknik/ek alanları değişiklik gibi göstermemek için yeni alanları esas al.
      const keys = Object.keys(newValue);
      return keys.flatMap((key) => changedRows(comparableOld[key], newValue[key], [...path, key]));
    }

    if (same(oldValue, newValue)) return [];
    return [{ path, oldValue, newValue }];
  };

  const primitiveText = (value) => {
    if (value === null || value === undefined || value === '') return '—';
    if (typeof value === 'boolean') return value ? 'Evet' : 'Hayır';
    const raw = String(value);
    return optionLabels[raw] || raw;
  };

  const complexText = (value) => {
    if (!Array.isArray(value) && !(value && typeof value === 'object')) return primitiveText(value);
    if (Array.isArray(value)) {
      if (value.length === 0) return 'Kayıt yok';
      return value.map((item, index) => {
        if (item && typeof item === 'object') {
          const fields = Object.entries(item)
            .filter(([key]) => !['id', 'created_at', 'updated_at'].includes(key))
            .map(([key, fieldValue]) => `${humanLabel(key)}: ${complexText(fieldValue)}`);
          return `${index + 1}. ${fields.join(' · ')}`;
        }
        return `${index + 1}. ${primitiveText(item)}`;
      }).join('\n');
    }
    return Object.entries(value)
      .filter(([key]) => !['id', 'created_at', 'updated_at'].includes(key))
      .map(([key, fieldValue]) => `${humanLabel(key)}: ${complexText(fieldValue)}`)
      .join('\n');
  };

  const renderChanges = (oldRaw, newRaw) => {
    const container = modal.querySelector('[data-log-modal-changes]');
    container.replaceChildren();

    const oldValue = parseValue(oldRaw);
    const newValue = parseValue(newRaw);
    const rows = changedRows(oldValue, newValue);

    if (rows.length === 0) {
      const empty = document.createElement('div');
      empty.className = 'logNoChanges';
      empty.textContent = 'Değiştirilen alan bulunmuyor.';
      container.appendChild(empty);
      return;
    }

    rows.forEach((row) => {
      const item = document.createElement('article');
      item.className = 'logChangeRow';

      const title = document.createElement('b');
      title.className = 'logChangeLabel';
      title.textContent = row.path.map(humanLabel).join(' › ') || 'Değişiklik';

      const comparison = document.createElement('div');
      comparison.className = 'logChangeComparison';

      const oldBox = document.createElement('div');
      oldBox.className = 'logValueBox isOld';
      oldBox.innerHTML = '<span>Önceki</span>';
      const oldText = document.createElement('p');
      oldText.textContent = complexText(row.oldValue);
      oldBox.appendChild(oldText);

      const arrow = document.createElement('span');
      arrow.className = 'logChangeArrow';
      arrow.textContent = '→';

      const newBox = document.createElement('div');
      newBox.className = 'logValueBox isNew';
      newBox.innerHTML = '<span>Yeni</span>';
      const newText = document.createElement('p');
      newText.textContent = complexText(row.newValue);
      newBox.appendChild(newText);

      comparison.append(oldBox, arrow, newBox);
      item.append(title, comparison);
      container.appendChild(item);
    });
  };

  document.querySelectorAll('[data-log-detail]').forEach((button) => {
    button.addEventListener('click', () => {
      modal.querySelector('[data-log-modal-title]').textContent = button.dataset.logTitle || 'Log Detayı';
      modal.querySelector('[data-log-modal-description]').textContent = button.dataset.logDescription || '';
      renderChanges(button.dataset.logOld || '', button.dataset.logNew || '');
      modal.querySelector('[data-log-modal-agent]').textContent = button.dataset.logAgent || '—';

      const error = button.dataset.logError || '';
      const errorRow = modal.querySelector('[data-log-error-row]');
      modal.querySelector('[data-log-modal-error]').textContent = error || '—';
      errorRow.hidden = !error;

      modal.classList.add('open');
      document.body.classList.add('modalOpen');
    });
  });
})();
