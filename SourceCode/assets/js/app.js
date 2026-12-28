(() => {
  'use strict';

  const sidebar = document.querySelector('.navbar');
  const overlay = document.querySelector('[data-overlay]');
  const menuButton = document.querySelector('[data-menu-toggle]');

  const closeMenu = () => {
    sidebar?.classList.remove('open');
    overlay?.classList.remove('open');
  };

  menuButton?.addEventListener('click', () => {
    sidebar?.classList.toggle('open');
    overlay?.classList.toggle('open');
  });
  overlay?.addEventListener('click', closeMenu);

  const userButton = document.querySelector('[data-user-menu]');
  const userDropdown = document.querySelector('[data-user-dropdown]');
  userButton?.addEventListener('click', () => userDropdown?.classList.toggle('open'));
  document.addEventListener('click', (event) => {
    if (!userButton?.contains(event.target) && !userDropdown?.contains(event.target)) {
      userDropdown?.classList.remove('open');
    }
  });

  const transferTable = document.querySelector('[data-transfer-table]');
  const returnTable = document.querySelector('[data-return-table]');
  const typeButtons = [...document.querySelectorAll('[data-type-button]')];
  const search = document.querySelector('[data-table-search]');
  const status = document.querySelector('[data-status-filter]');
  const city = document.querySelector('[data-city-filter]');
  const count = document.querySelector('[data-result-count]');
  const serverPaging = document.body.dataset.serverPaging === '1';
  let activeType = document.body.dataset.initialTab === 'return' ? 'return' : 'transfer';

  const currentRows = () => [...document.querySelectorAll(`[data-request-row][data-table-type="${activeType}"]`)];

  const applyFilters = () => {
    if (serverPaging) return;
    const q = (search?.value || '').toLocaleLowerCase('tr');
    const st = status?.value || '';
    const ct = city?.value || '';
    let visible = 0;

    currentRows().forEach((row) => {
      const text = (row.textContent || '').toLocaleLowerCase('tr');
      const matchText = !q || text.includes(q);
      const matchStatus = !st
        || (st === 'aksiyon_bekliyor' ? row.dataset.pending === '1' : row.dataset.status === st);
      const matchCity = !ct || row.dataset.city === ct || row.dataset.owner === ct;
      const show = matchText && matchStatus && matchCity;
      row.hidden = !show;
      if (show) visible += 1;
    });

    if (count) count.textContent = String(visible);
  };

  const activateType = (type, resetFilters = true) => {
    activeType = type === 'return' ? 'return' : 'transfer';
    typeButtons.forEach((button) => button.classList.toggle('on', button.dataset.typeButton === activeType));
    transferTable?.toggleAttribute('hidden', activeType !== 'transfer');
    returnTable?.toggleAttribute('hidden', activeType !== 'return');

    if (resetFilters && !serverPaging) {
      if (search) search.value = '';
      if (status) status.value = '';
      if (city) city.value = '';
    }
    applyFilters();
  };

  [search, status, city].forEach((element) => element?.addEventListener('input', applyFilters));
  typeButtons.forEach((button) => button.addEventListener('click', () => activateType(button.dataset.typeButton, false)));
  activateType(activeType, false);

  document.querySelectorAll('[data-request-filter-form]').forEach((form) => {
    const submitFilters = () => {
      if (form.dataset.submitting === '1') return;
      form.dataset.submitting = '1';
      window.setTimeout(() => {
        if (typeof form.requestSubmit === 'function') {
          form.requestSubmit();
        } else {
          form.submit();
        }
      }, 0);
    };

    let searchTimer = 0;
    form.querySelectorAll('select').forEach((field) => {
      field.addEventListener('change', submitFilters);
    });
    form.querySelectorAll('input[type="search"]').forEach((field) => {
      field.addEventListener('input', () => {
        window.clearTimeout(searchTimer);
        searchTimer = window.setTimeout(submitFilters, 450);
      });
    });
  });

  const closeModal = (modal) => {
    modal?.classList.remove('open');
    if (![...document.querySelectorAll('.modal')].some((item) => item.classList.contains('open'))) {
      document.body.classList.remove('modalOpen');
    }
  };

  const openModal = (modal) => {
    modal?.classList.add('open');
    document.body.classList.add('modalOpen');
    setTimeout(() => modal?.querySelector('input, select, textarea')?.focus(), 50);
  };

  const detailBody = document.querySelector('[data-detail-body]');
  const detailModal = document.getElementById('detail');
  const editBody = document.querySelector('[data-edit-body]');
  const editModal = document.getElementById('edit-request');


  const refreshRepairFormState = (form) => {
    if (!form) return;
    const statusSelect = form.querySelector('[data-repair-status]');
    const serviceAfterSelect = form.querySelector('[data-service-after]');
    const stockNoteInput = form.querySelector('[data-stock-note]');
    const isRepaired = statusSelect?.value === 'tamir_edildi';

    if (serviceAfterSelect) {
      serviceAfterSelect.disabled = !isRepaired;
      serviceAfterSelect.closest('.field')?.classList.toggle('isDisabled', !isRepaired);
      if (!isRepaired) serviceAfterSelect.value = 'ile_geri_gonder';
    }

    const stockEnabled = isRepaired && serviceAfterSelect?.value === 'istanbul_stok';
    if (stockNoteInput) {
      stockNoteInput.disabled = !stockEnabled;
      stockNoteInput.closest('.field')?.classList.toggle('isDisabled', !stockEnabled);
      if (!stockEnabled) stockNoteInput.value = '';
    }
  };

  const initRepairForms = (root = document) => {
    root.querySelectorAll('.repairForm').forEach(refreshRepairFormState);
  };

  document.addEventListener('change', (event) => {
    const changedField = event.target.closest?.('[data-repair-status], [data-service-after]');
    if (!changedField) return;
    refreshRepairFormState(changedField.closest('.repairForm'));
  });

  const loadDetail = async (detailUrl) => {
    if (!detailUrl || !detailBody || !detailModal) return;

    openModal(detailModal);
    detailBody.innerHTML = '<div class="detailLoading">Talep bilgileri yükleniyor…</div>';
    try {
      const response = await fetch(detailUrl, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin'
      });
      const html = await response.text();
      if (!response.ok) {
        throw new Error(html || 'Talep bilgileri yüklenemedi.');
      }
      detailBody.innerHTML = html;
      initRepairForms(detailBody);
    } catch (error) {
      const message = error instanceof Error ? error.message : 'Talep bilgileri yüklenemedi.';
      detailBody.innerHTML = `<div class="detailError">${message}</div>`;
    }
  };

  document.querySelectorAll('[data-modal-open]').forEach((button) => {
    button.addEventListener('click', () => {
      const detailUrl = button.dataset.detailUrl;
      if (detailUrl) {
        loadDetail(detailUrl);
        return;
      }

      const modal = document.getElementById(button.dataset.modalOpen);
      openModal(modal);
    });
  });

  const loadEdit = async (editUrl) => {
    if (!editUrl || !editBody || !editModal) return;
    openModal(editModal);
    editBody.innerHTML = '<div class="detailLoading">Düzenleme formu yükleniyor…</div>';
    try {
      const response = await fetch(editUrl, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin'
      });
      const html = await response.text();
      if (!response.ok) throw new Error(html || 'Düzenleme formu yüklenemedi.');
      editBody.innerHTML = html;
    } catch (error) {
      editBody.innerHTML = `<div class="detailError">${error instanceof Error ? error.message : 'Düzenleme formu yüklenemedi.'}</div>`;
    }
  };

  document.querySelectorAll('[data-edit-url]').forEach((button) => {
    button.addEventListener('click', () => loadEdit(button.dataset.editUrl));
  });

  const initialDetailUrl = document.body.dataset.initialDetailUrl || '';
  if (initialDetailUrl) {
    window.setTimeout(() => loadDetail(initialDetailUrl), 80);
  }

  document.querySelectorAll('[data-modal-close]').forEach((button) => {
    button.addEventListener('click', () => closeModal(button.closest('.modal')));
  });

  document.addEventListener('click', (event) => {
    const closeButton = event.target.closest?.('[data-modal-close]');
    if (closeButton) closeModal(closeButton.closest('.modal'));
  });

  document.querySelectorAll('.modal').forEach((modal) => {
    modal.addEventListener('mousedown', (event) => {
      if (event.target === modal) closeModal(modal);
    });
  });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      closeModal(document.querySelector('.modal.open'));
      closeMenu();
    }
  });

  const deviceList = document.querySelector('[data-device-list]');
  const addDeviceButton = document.querySelector('[data-device-add]');
  const removeCurrentDeviceButton = document.querySelector('[data-device-remove-current]');
  const previousDeviceButton = document.querySelector('[data-device-prev]');
  const nextDeviceButton = document.querySelector('[data-device-next]');
  const currentDeviceLabel = document.querySelector('[data-device-current]');
  const totalDeviceLabel = document.querySelector('[data-device-total]');
  const returnForm = document.querySelector('[data-return-form]');
  let activeDeviceIndex = 0;

  const deviceCards = () => [...document.querySelectorAll('[data-device-card]')];

  const showDevice = (requestedIndex) => {
    const cards = deviceCards();
    if (cards.length === 0) return;

    activeDeviceIndex = Math.max(0, Math.min(requestedIndex, cards.length - 1));
    cards.forEach((card, index) => card.classList.toggle('is-active', index === activeDeviceIndex));

    if (currentDeviceLabel) currentDeviceLabel.textContent = String(activeDeviceIndex + 1);
    if (totalDeviceLabel) totalDeviceLabel.textContent = String(cards.length);
    if (previousDeviceButton) previousDeviceButton.disabled = activeDeviceIndex === 0;
    if (nextDeviceButton) nextDeviceButton.disabled = activeDeviceIndex === cards.length - 1;
    if (removeCurrentDeviceButton) removeCurrentDeviceButton.disabled = cards.length === 1;
  };

  const reindexDevices = () => {
    const cards = deviceCards();
    cards.forEach((card, index) => {
      const number = card.querySelector('[data-device-number]');
      if (number) number.textContent = String(index + 1);

      card.querySelectorAll('[name]').forEach((field) => {
        field.name = field.name.replace(/cihazlar\[\d+\]/, `cihazlar[${index}]`);
      });
    });

    showDevice(activeDeviceIndex);
  };

  previousDeviceButton?.addEventListener('click', () => showDevice(activeDeviceIndex - 1));
  nextDeviceButton?.addEventListener('click', () => showDevice(activeDeviceIndex + 1));

  addDeviceButton?.addEventListener('click', () => {
    const firstCard = deviceList?.querySelector('[data-device-card]');
    if (!deviceList || !firstCard) return;

    const cardCount = deviceCards().length;
    if (cardCount >= 25) {
      window.alert('Tek arıza talebinde en fazla 25 cihaz ekleyebilirsiniz.');
      return;
    }

    const clone = firstCard.cloneNode(true);
    clone.classList.remove('is-active');
    clone.querySelectorAll('input, textarea, select').forEach((field) => {
      if (field.type === 'date' && field.name.endsWith('[tarih]')) {
        const today = new Date().toISOString().slice(0, 10);
        field.value = today;
        field.readOnly = true;
      } else if (field.type === 'date' && field.name.endsWith('[ariza_tespit_tarihi]')) {
        field.value = '';
        field.max = new Date().toISOString().slice(0, 10);
      } else {
        field.value = '';
      }
    });

    deviceList.appendChild(clone);
    activeDeviceIndex = cardCount;
    reindexDevices();
    clone.querySelector('input, select, textarea')?.focus();
  });

  removeCurrentDeviceButton?.addEventListener('click', () => {
    const cards = deviceCards();
    if (cards.length <= 1) return;

    cards[activeDeviceIndex]?.remove();
    activeDeviceIndex = Math.min(activeDeviceIndex, cards.length - 2);
    reindexDevices();
  });

  returnForm?.addEventListener('invalid', (event) => {
    const card = event.target.closest?.('[data-device-card]');
    if (!card) return;

    const index = deviceCards().indexOf(card);
    if (index >= 0) showDevice(index);
  }, true);

  showDevice(0);

  const reindexEditDevices = (form) => {
    const cards = [...form.querySelectorAll('[data-edit-device-card]')];
    cards.forEach((card, index) => {
      const number = card.querySelector('[data-edit-device-number]');
      if (number) number.textContent = String(index + 1);
      card.querySelectorAll('[name]').forEach((field) => {
        field.name = field.name.replace(/cihazlar\[\d+\]/, `cihazlar[${index}]`);
      });
      const removeButton = card.querySelector('[data-edit-device-remove]');
      if (removeButton) removeButton.disabled = cards.length === 1;
    });
  };

  document.addEventListener('click', (event) => {
    const addButton = event.target.closest?.('[data-edit-device-add]');
    if (addButton) {
      const form = addButton.closest('[data-edit-return-form]');
      const list = form?.querySelector('[data-edit-device-list]');
      const cards = form ? [...form.querySelectorAll('[data-edit-device-card]')] : [];
      if (!form || !list || cards.length === 0) return;
      if (cards.length >= 25) {
        window.alert('Bir arıza talebinde en fazla 25 cihaz bulunabilir.');
        return;
      }

      const clone = cards[0].cloneNode(true);
      clone.querySelectorAll('input, textarea, select').forEach((field) => {
        if (field.type === 'date' && field.name.endsWith('[tarih]')) {
          field.value = new Date().toISOString().slice(0, 10);
          field.readOnly = true;
        } else {
          field.value = '';
        }
        if (field.type === 'date' && field.name.endsWith('[ariza_tespit_tarihi]')) {
          field.max = new Date().toISOString().slice(0, 10);
        }
      });
      const subtitle = clone.querySelector('[data-edit-device-subtitle]');
      if (subtitle) subtitle.textContent = 'Yeni cihaz';
      list.appendChild(clone);
      reindexEditDevices(form);
      clone.querySelector('input, select, textarea')?.focus();
      return;
    }

    const removeButton = event.target.closest?.('[data-edit-device-remove]');
    if (removeButton) {
      const form = removeButton.closest('[data-edit-return-form]');
      const cards = form ? [...form.querySelectorAll('[data-edit-device-card]')] : [];
      if (!form || cards.length <= 1) {
        window.alert('Arıza talebinde en az bir cihaz kalmalıdır.');
        return;
      }
      removeButton.closest('[data-edit-device-card]')?.remove();
      reindexEditDevices(form);
    }
  });

  document.addEventListener('input', (event) => {
    const field = event.target.closest?.('[data-edit-device-card] [name$="[marka_model]"]');
    if (!field) return;
    const subtitle = field.closest('[data-edit-device-card]')?.querySelector('[data-edit-device-subtitle]');
    if (subtitle) subtitle.textContent = field.value.trim() || 'Yeni cihaz';
  });

  const flash = document.querySelector('[data-flash-message]');
  if (flash) {
    const dismissFlash = () => {
      if (!flash.isConnected) return;
      flash.classList.add('alertHide');
      window.setTimeout(() => flash.remove(), 250);
    };

    flash.querySelector('[data-flash-close]')?.addEventListener('click', dismissFlash);
    window.setTimeout(dismissFlash, 5500);
  }

  const transferForm = document.querySelector('#new-transfer form');
  const requestCitySelect = transferForm?.querySelector('[name="talep_eden_il_id"]');
  const ownerCitySelect = transferForm?.querySelector('[name="sahip_il_id"]');

  const validateTransferCities = () => {
    if (!requestCitySelect || !ownerCitySelect) return true;
    const sameCity = requestCitySelect.value !== '' && requestCitySelect.value === ownerCitySelect.value;
    ownerCitySelect.setCustomValidity(sameCity ? 'Talep eden il ile transferi gönderecek il aynı olamaz.' : '');
    return !sameCity;
  };

  requestCitySelect?.addEventListener('change', validateTransferCities);
  ownerCitySelect?.addEventListener('change', validateTransferCities);
  transferForm?.addEventListener('submit', (event) => {
    if (!validateTransferCities()) {
      event.preventDefault();
      ownerCitySelect?.reportValidity();
    }
  });
})();
