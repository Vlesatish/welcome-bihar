document.addEventListener('DOMContentLoaded', async () => {
  const urlInp = document.getElementById('portalUrl');
  const keyInp = document.getElementById('workerKey');
  const saveBtn = document.getElementById('saveBtn');
  const openBtn = document.getElementById('openPortalBtn');
  const statusBox = document.getElementById('statusBox');

  const stored = await chrome.storage.local.get(['portalUrl', 'workerKey']);
  urlInp.value = stored.portalUrl || 'https://bihargo.xyz';
  keyInp.value = stored.workerKey || '';

  const presetBtns = Array.from(document.querySelectorAll('.js-portal-preset'));
  const syncPresetHighlight = () => {
    const activeUrl = (urlInp.value || '').trim().replace(/\/+$/, '');
    presetBtns.forEach((btn) => {
      const isMatch = btn.dataset.url === activeUrl;
      btn.style.borderColor = isMatch ? '#2563eb' : '#cbd5e1';
      btn.style.color = isMatch ? '#1d4ed8' : '#0f172a';
    });
  };
  syncPresetHighlight();
  urlInp.addEventListener('input', syncPresetHighlight);
  presetBtns.forEach((btn) => {
    btn.addEventListener('click', () => {
      urlInp.value = btn.dataset.url || 'https://bihargo.xyz';
      syncPresetHighlight();
      saveBtn.click();
    });
  });

  function showStatus(ok, msg) {
    statusBox.className = 'status ' + (ok ? 'ok' : 'err');
    statusBox.textContent = msg;
  }

  saveBtn.addEventListener('click', async () => {
    const portalUrl = urlInp.value.trim().replace(/\/+$/, '');
    const workerKey = keyInp.value.trim();
    if (!portalUrl || !workerKey) {
      showStatus(false, 'Enter both Portal URL and Worker API Key.');
      return;
    }

    saveBtn.disabled = true;
    saveBtn.textContent = 'Testing...';
    await chrome.storage.local.set({ portalUrl, workerKey });

    chrome.runtime.sendMessage({ type: 'FETCH_QUEUE' }, (res) => {
      saveBtn.disabled = false;
      saveBtn.textContent = 'Save & Test Connection';
      if (res && res.success) {
        showStatus(true, `Connected! Pending Ration Card queue: ${res.count}`);
      } else {
        showStatus(false, (res && res.message) ? res.message : 'Connection failed.');
      }
    });
  });

  openBtn.addEventListener('click', () => {
    chrome.tabs.create({ url: 'https://br.smartpds.nic.in' });
  });
});
