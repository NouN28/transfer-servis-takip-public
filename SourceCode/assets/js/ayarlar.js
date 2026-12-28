(() => {
  const tabs = [...document.querySelectorAll('[data-settings-tab]')];
  const panels = [...document.querySelectorAll('[data-settings-panel]')];
  if (!tabs.length || !panels.length) return;

  const openTab = (name, updateHash = true) => {
    const target = panels.find((panel) => panel.dataset.settingsPanel === name);
    if (!target) return;

    tabs.forEach((tab) => tab.classList.toggle('is-active', tab.dataset.settingsTab === name));
    panels.forEach((panel) => panel.classList.toggle('is-active', panel === target));

    if (updateHash && window.history?.replaceState) {
      window.history.replaceState(null, '', `#${name}`);
    }
  };

  tabs.forEach((tab) => tab.addEventListener('click', () => openTab(tab.dataset.settingsTab)));

  const initial = window.location.hash.replace('#', '');
  if (initial) openTab(initial, false);
})();
