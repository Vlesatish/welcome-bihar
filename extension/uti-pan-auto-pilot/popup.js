document.addEventListener('DOMContentLoaded', () => {
  const DEFAULT_PORTAL_URL = 'https://bihargo.xyz';

  const queueCountBadge = document.getElementById('queueCountBadge');
  const autoPollToggle = document.getElementById('autoPollToggle');
  const pollStatusText = document.getElementById('pollStatusText');
  const candEmpty = document.getElementById('candEmpty');
  const candDetails = document.getElementById('candDetails');
  const cRef = document.getElementById('cRef');
  const cName = document.getElementById('cName');
  const cGenDob = document.getElementById('cGenDob');
  const cFather = document.getElementById('cFather');
  const cAadhaar = document.getElementById('cAadhaar');
  const cMobile = document.getElementById('cMobile');
  const portalUrlInput = document.getElementById('portalUrlInput');
  const workerKeyInput = document.getElementById('workerKeyInput');
  const btnSavePortal = document.getElementById('btnSavePortal');
  const btnCheckNow = document.getElementById('btnCheckNow');
  const btnOpenUti = document.getElementById('btnOpenUti');
  const btnOpenDocUpload = document.getElementById('btnOpenDocUpload');
  const btnMarkComplete = document.getElementById('btnMarkComplete');
  const btnMarkReject = document.getElementById('btnMarkReject');
  const statusMsg = document.getElementById('statusMsg');

  let activeCand = null;

  function setStatus(msg, color = '#34d399') {
    statusMsg.textContent = msg;
    statusMsg.style.color = color;
  }

  function renderState() {
    chrome.storage.local.get([
      'portalUrl',
      'workerApiKey',
      'autoPollEnabled',
      'lastQueueCount',
      'lastQueueError',
      'currentCandidate',
      'queueList',
      'lastStatus',
      'lastStatusColor'
    ], (res) => {
      portalUrlInput.value = res.portalUrl || DEFAULT_PORTAL_URL;
      if (workerKeyInput) workerKeyInput.value = res.workerApiKey || '';
      autoPollToggle.checked = res.autoPollEnabled !== false;

      const count = res.lastQueueCount || 0;
      queueCountBadge.textContent = `Queue: ${count}`;

      if (res.lastQueueError) {
        pollStatusText.textContent = `Error: ${res.lastQueueError}`;
        pollStatusText.style.color = '#f87171';
      } else {
        pollStatusText.textContent = autoPollToggle.checked ? 'Auto-polling every 5s' : 'Paused';
        pollStatusText.style.color = autoPollToggle.checked ? '#34d399' : '#94a3b8';
      }

      const queueItems = Array.isArray(res.queueList) ? res.queueList : [];
      if (count === 0 || queueItems.length === 0) {
        activeCand = null;
        candEmpty.style.display = 'block';
        candEmpty.innerHTML = '✨ <b>Queue is Empty</b><br><span style="font-size:10.5px;color:#94a3b8;">No active application. Extension will automatically start when a new application is submitted on Welcome Bihar.</span>';
        candDetails.style.display = 'none';
        btnOpenUti.style.opacity = '0.5';
        btnMarkComplete.style.opacity = '0.5';
        btnMarkReject.style.opacity = '0.5';
      } else {
        activeCand = res.currentCandidate || queueItems[0];
        candEmpty.style.display = 'none';
        candDetails.style.display = 'block';
        cRef.textContent = activeCand.app_ref || `#${activeCand.id}`;
        cName.textContent = activeCand.full_name || '-';
        cGenDob.textContent = `${activeCand.gender || '-'} / ${activeCand.dob || '-'}`;
        cFather.textContent = activeCand.father_name || '-';
        cAadhaar.textContent = activeCand.aadhaar_no || '-';
        cMobile.textContent = activeCand.mobile_no || '-';
        btnOpenUti.style.opacity = '1';
        btnMarkComplete.style.opacity = '1';
        btnMarkReject.style.opacity = '1';
      }

      if (res.lastStatus) {
        setStatus(res.lastStatus, res.lastStatusColor || '#38bdf8');
      }
    });
  }

  renderState();
  chrome.storage.onChanged.addListener(() => renderState());

  autoPollToggle.addEventListener('change', () => {
    chrome.storage.local.set({ autoPollEnabled: autoPollToggle.checked }, () => {
      renderState();
      if (autoPollToggle.checked) {
        chrome.runtime.sendMessage({ action: 'checkQueueNow', force: true });
      }
    });
  });

  const presetBtns = Array.from(document.querySelectorAll('.js-portal-preset'));

  function syncPresetHighlight() {
    const activeUrl = (portalUrlInput.value || '').trim().replace(/\/+$/, '');
    presetBtns.forEach((btn) => {
      const isMatch = btn.dataset.url === activeUrl;
      btn.style.borderColor = isMatch ? '#38bdf8' : '#475569';
      btn.style.color = isMatch ? '#38bdf8' : '#f8fafc';
    });
  }

  function savePortalSettings(msg) {
    const url = (portalUrlInput.value || '').trim().replace(/\/+$/, '') || DEFAULT_PORTAL_URL;
    const key = workerKeyInput ? (workerKeyInput.value || '').trim() : '';
    portalUrlInput.value = url;
    syncPresetHighlight();
    chrome.storage.local.set({ portalUrl: url, workerApiKey: key }, () => {
      setStatus(msg || 'Portal URL & Worker Key saved ✅');
      chrome.runtime.sendMessage({ action: 'checkQueueNow', force: true });
    });
  }

  syncPresetHighlight();
  portalUrlInput.addEventListener('input', syncPresetHighlight);
  presetBtns.forEach((btn) => {
    btn.addEventListener('click', () => {
      portalUrlInput.value = btn.dataset.url || DEFAULT_PORTAL_URL;
      savePortalSettings(`Portal switched to ${portalUrlInput.value} ✅`);
    });
  });

  btnSavePortal.addEventListener('click', () => {
    savePortalSettings('Portal URL & Worker Key saved ✅');
  });

  btnCheckNow.addEventListener('click', () => {
    setStatus('Checking queue & launching...', '#38bdf8');
    chrome.runtime.sendMessage({ action: 'checkQueueNow', force: true }, (res) => {
      if (res && res.success) {
        setStatus(`Queue checked (${res.count} pending) ✅`);
        if (res.count === 0) {
          chrome.storage.local.remove(['currentCandidate', 'currentUtiRefNo'], renderState);
        }
      } else {
        setStatus(res?.error || 'Check failed', '#f87171');
      }
      renderState();
    });
  });

  btnOpenUti.addEventListener('click', () => {
    if (!activeCand) return;
    chrome.runtime.sendMessage({ action: 'launchCandidate', candidate: activeCand }, () => {
      setStatus('Opening vleHome.action... 🚀', '#38bdf8');
    });
  });

  btnOpenDocUpload.addEventListener('click', () => {
    setStatus('Opening UTI Document Upload Page... 📂', '#0ea5e9');
    chrome.runtime.sendMessage({ action: 'openDocUploadPage' });
  });

  btnMarkComplete.addEventListener('click', () => {
    if (!activeCand) return;
    chrome.runtime.sendMessage({
      action: 'candidateCompleted',
      appId: activeCand.id,
      appRef: String(activeCand.app_ref || '').replace(/^#+/, '').trim()
    }, (res) => {
      setStatus(res?.success ? 'Marked Completed & Cleared ✅' : (res?.error || 'Failed'), res?.success ? '#34d399' : '#f87171');
      chrome.storage.local.remove(['currentCandidate', 'currentUtiRefNo'], renderState);
    });
  });

  btnMarkReject.addEventListener('click', () => {
    if (!activeCand) return;
    const reason = prompt('Rejection reason:', 'Rejected from UTI PAN Auto-Pilot');
    if (reason === null) return;
    chrome.runtime.sendMessage({
      action: 'candidateRejected',
      appId: activeCand.id,
      appRef: activeCand.app_ref,
      reason: reason.trim() || 'Rejected from extension'
    }, (res) => {
      setStatus(res?.success ? 'Marked Rejected & Refunded ✅' : (res?.error || 'Failed'), res?.success ? '#34d399' : '#f87171');
    });
  });
});
