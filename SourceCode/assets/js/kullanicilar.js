(() => {
  'use strict';

  const modal = document.getElementById('city-assignment');
  const form = modal?.querySelector('[data-city-assignment-form]');
  const userIdInput = modal?.querySelector('[data-assignment-user-id]');
  const userName = modal?.querySelector('[data-assignment-user-name]');
  const citySearch = modal?.querySelector('[data-city-search]');
  const cityOptions = [...(modal?.querySelectorAll('[data-city-option]') || [])];
  const cityCheckboxes = cityOptions.map((option) => option.querySelector('input[type="checkbox"]')).filter(Boolean);
  const selectedCount = modal?.querySelector('[data-selected-city-count]');

  const updateCount = () => {
    if (selectedCount) {
      selectedCount.textContent = String(cityCheckboxes.filter((box) => box.checked).length);
    }
  };

  document.querySelectorAll('[data-assign-user-id]').forEach((button) => {
    button.addEventListener('click', () => {
      let selectedIds = [];
      try {
        selectedIds = JSON.parse(button.dataset.assignCityIds || '[]').map(Number);
      } catch (_) {
        selectedIds = [];
      }

      if (userIdInput) userIdInput.value = button.dataset.assignUserId || '';
      if (userName) userName.textContent = button.dataset.assignUserName || 'Kullanıcı';
      if (citySearch) citySearch.value = '';
      cityOptions.forEach((option) => { option.hidden = false; });
      cityCheckboxes.forEach((checkbox) => {
        checkbox.checked = selectedIds.includes(Number(checkbox.value));
      });
      updateCount();
    });
  });

  cityCheckboxes.forEach((checkbox) => checkbox.addEventListener('change', updateCount));

  citySearch?.addEventListener('input', () => {
    const query = (citySearch.value || '').trim().toLocaleLowerCase('tr');
    cityOptions.forEach((option) => {
      option.hidden = query !== '' && !(option.dataset.cityName || '').includes(query);
    });
  });

  modal?.querySelector('[data-city-select-all]')?.addEventListener('click', () => {
    cityOptions.forEach((option) => {
      const checkbox = option.querySelector('input[type="checkbox"]');
      if (checkbox && !option.hidden) checkbox.checked = true;
    });
    updateCount();
  });

  modal?.querySelector('[data-city-clear]')?.addEventListener('click', () => {
    cityCheckboxes.forEach((checkbox) => { checkbox.checked = false; });
    updateCount();
  });

  const userSearch = document.querySelector('[data-user-search]');
  userSearch?.addEventListener('input', () => {
    const query = (userSearch.value || '').trim().toLocaleLowerCase('tr');
    document.querySelectorAll('[data-user-row]').forEach((row) => {
      row.hidden = query !== '' && !(row.textContent || '').toLocaleLowerCase('tr').includes(query);
    });
  });

  form?.addEventListener('submit', () => {
    form.querySelector('button[type="submit"]')?.setAttribute('disabled', 'disabled');
  });
})();

(() => {
  'use strict';

  const accessModal = document.getElementById('user-access');
  const accessUserId = accessModal?.querySelector('[data-access-user-id]');
  const accessUserName = accessModal?.querySelector('[data-access-user-name]');
  const accessRole = accessModal?.querySelector('[data-access-role]');
  const accessActive = accessModal?.querySelector('[data-access-active]');

  document.querySelectorAll('button[data-access-user-id]').forEach((button) => {
    button.addEventListener('click', () => {
      if (accessUserId) accessUserId.value = button.dataset.accessUserId || '';
      if (accessUserName) accessUserName.textContent = button.dataset.accessUserName || 'Kullanıcı';
      if (accessRole) accessRole.value = button.dataset.accessUserRole || 'il_sorumlusu';
      if (accessActive) accessActive.checked = button.dataset.accessUserActive === '1';
    });
  });

  const createForm = document.querySelector('[data-user-create-form]');
  const createRole = createForm?.querySelector('[data-create-role]');
  const createCitySection = createForm?.querySelector('[data-create-city-section]');
  const createCitySearch = createForm?.querySelector('[data-create-city-search]');
  const createCityOptions = [...(createForm?.querySelectorAll('[data-create-city-option]') || [])];

  const syncCreateRole = () => {
    const isAdmin = createRole?.value === 'admin';
    if (createCitySection) createCitySection.hidden = Boolean(isAdmin);
    if (isAdmin) {
      createCityOptions.forEach((option) => {
        const checkbox = option.querySelector('input[type="checkbox"]');
        if (checkbox) checkbox.checked = false;
      });
    }
  };

  createRole?.addEventListener('change', syncCreateRole);
  syncCreateRole();

  createCitySearch?.addEventListener('input', () => {
    const query = (createCitySearch.value || '').trim().toLocaleLowerCase('tr');
    createCityOptions.forEach((option) => {
      option.hidden = query !== '' && !(option.dataset.cityName || '').includes(query);
    });
  });

  createForm?.addEventListener('submit', () => {
    createForm.querySelector('button[type="submit"]')?.setAttribute('disabled', 'disabled');
  });

  accessModal?.querySelector('form')?.addEventListener('submit', () => {
    accessModal.querySelector('button[type="submit"]')?.setAttribute('disabled', 'disabled');
  });
})();
