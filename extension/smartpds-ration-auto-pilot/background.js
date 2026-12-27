// Welcome Bihar - Smart PDS 2.0 Auto-Pilot Background Service Worker

const DEFAULT_SETTINGS = {
  portalUrl: 'https://bihargo.xyz',
  workerKey: ''
};

async function getConfig() {
  const stored = await chrome.storage.local.get(['portalUrl', 'workerKey']);
  return {
    portalUrl: (stored.portalUrl || DEFAULT_SETTINGS.portalUrl).replace(/\/+$/, ''),
    workerKey: (stored.workerKey || '').trim()
  };
}

async function apiRequest(path, method = 'GET', bodyObj = null) {
  const cfg = await getConfig();
  if (!cfg.portalUrl || !cfg.workerKey) {
    return { success: false, message: 'Set Portal URL & Worker Key in extension popup first.' };
  }

  const headers = {
    'Accept': 'application/json',
    'X-Worker-Key': cfg.workerKey
  };
  const opts = { method, headers };
  if (bodyObj !== null && method !== 'GET') {
    headers['Content-Type'] = 'application/json';
    opts.body = JSON.stringify(bodyObj);
  }

  try {
    const res = await fetch(cfg.portalUrl + path, opts);
    const text = await res.text();
    let json = null;
    try { json = JSON.parse(text); } catch (_) {}
    if (!json) {
      return { success: false, message: `Invalid response (HTTP ${res.status})` };
    }
    return json;
  } catch (err) {
    return { success: false, message: err.message || 'Network error' };
  }
}

async function fetchFileAsBase64(fileUrl) {
  const cfg = await getConfig();
  if (!fileUrl) return { success: false, message: 'Empty URL' };

  try {
    const portalBase = String(cfg.portalUrl || 'https://bihargo.xyz').trim().replace(/\/+$/, '');
    let targetUrl = String(fileUrl).trim();
    const uploadIdx = targetUrl.indexOf('/uploads/');
    if (uploadIdx !== -1) {
      targetUrl = portalBase + targetUrl.substring(uploadIdx);
    } else {
      targetUrl = targetUrl.replace(/^https?:\/\/(?:(?:www\.|welcome\.)?(?:bihargo\.xyz|supershop24\.in|welcomebihar\.in)|localhost(?::\d+)?|127\.0\.0\.1(?::\d+)?)/i, portalBase);
      if (targetUrl.startsWith('/')) {
        targetUrl = portalBase + targetUrl;
      }
    }

    if (cfg.workerKey && !targetUrl.includes('worker_key=')) {
      targetUrl += (targetUrl.includes('?') ? '&' : '?') + 'worker_key=' + encodeURIComponent(cfg.workerKey);
    }

    const res = await fetch(targetUrl, {
      method: 'GET',
      headers: cfg.workerKey ? { 'X-Worker-Key': cfg.workerKey } : {}
    });
    if (!res.ok) {
      return { success: false, message: `HTTP ${res.status} (${targetUrl})` };
    }
    const buf = await res.arrayBuffer();
    const bytes = new Uint8Array(buf);
    let binary = '';
    const chunk = 0x8000;
    for (let i = 0; i < bytes.length; i += chunk) {
      binary += String.fromCharCode.apply(null, bytes.subarray(i, i + chunk));
    }
    const base64 = btoa(binary);
    const cleanPath = targetUrl.split('?')[0];
    const filename = cleanPath.substring(cleanPath.lastIndexOf('/') + 1) || 'document.jpg';
    let mime = (res.headers.get('content-type') || '').split(';')[0].trim().toLowerCase();
    if (!mime || mime === 'application/octet-stream' || mime === 'binary/octet-stream') {
      const ext = filename.includes('.') ? filename.split('.').pop().toLowerCase() : '';
      if (ext === 'png') mime = 'image/png';
      else if (ext === 'jpg' || ext === 'jpeg') mime = 'image/jpeg';
      else if (ext === 'pdf') mime = 'application/pdf';
      else if (ext === 'webp') mime = 'image/webp';
      else mime = 'image/jpeg';
    }
    return { success: true, base64, mime, filename };
  } catch (err) {
    return { success: false, message: err.message || 'Download failed' };
  }
}

chrome.runtime.onMessage.addListener((msg, _sender, sendResponse) => {
  if (!msg || !msg.type) return false;

  if (msg.type === 'GET_CONFIG') {
    getConfig().then(sendResponse);
    return true;
  }
  if (msg.type === 'FETCH_QUEUE') {
    apiRequest('/api/ration-card/queue?limit=30', 'GET').then(sendResponse);
    return true;
  }
  if (msg.type === 'START_APP') {
    apiRequest('/api/ration-card/start', 'POST', { id: msg.id }).then(sendResponse);
    return true;
  }
  if (msg.type === 'COMPLETE_APP') {
    apiRequest('/api/ration-card/complete', 'POST', {
      id: msg.id,
      smartpds_app_no: msg.smartpds_app_no || '',
      remarks: msg.remarks || 'Submitted via Smart PDS Auto-Pilot'
    }).then(sendResponse);
    return true;
  }
  if (msg.type === 'REJECT_APP') {
    apiRequest('/api/ration-card/reject', 'POST', {
      id: msg.id,
      reason: msg.reason || 'Rejected by operator'
    }).then(sendResponse);
    return true;
  }
  if (msg.type === 'FETCH_FILE') {
    fetchFileAsBase64(msg.url).then(sendResponse);
    return true;
  }
  return false;
});

async function reinjectSmartPdsTabs() {
  if (!chrome.scripting || !chrome.tabs) return;
  try {
    const tabs = await chrome.tabs.query({ url: 'https://br.smartpds.nic.in/*' });
    for (const tab of tabs) {
      if (!tab.id) continue;
      try {
        await chrome.scripting.executeScript({
          target: { tabId: tab.id },
          func: () => {
            try { if (typeof window.__WB_SMARTPDS_CLEANUP__ === 'function') window.__WB_SMARTPDS_CLEANUP__(); } catch (_) {}
            const old = document.getElementById('wb-spds-root');
            if (old) old.remove();
            window.__WB_SMARTPDS_LOADED__ = false;
          }
        });
        await chrome.scripting.executeScript({
          target: { tabId: tab.id },
          files: ['content/smartpds_auto.js']
        });
      } catch (_) {}
    }
  } catch (_) {}
}

chrome.runtime.onInstalled.addListener(() => {
  reinjectSmartPdsTabs();
});

