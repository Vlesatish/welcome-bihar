<?php
declare(strict_types=1);

/**
 * Shared Searchable Welcome Bihar Account Picker for Partner API Key creation.
 * Expects `$users` (array of user rows with id, name, mobile, email, center_name, role, balance).
 */
$pickerUsers = is_array($users ?? null) ? $users : [];
$pickerInitialJson = json_encode(array_map(static function (array $u): array {
    return [
        'id'          => (int)($u['id'] ?? 0),
        'name'        => (string)($u['name'] ?? ''),
        'mobile'      => (string)($u['mobile'] ?? ''),
        'email'       => (string)($u['email'] ?? ''),
        'center_name' => (string)($u['center_name'] ?? ''),
        'role'        => (string)($u['role'] ?? 'USER'),
        'balance'     => (float)($u['balance'] ?? 0),
    ];
}, $pickerUsers), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
?>
<div class="mb-2.5">
    <div class="d-flex align-items-center justify-content-between mb-1">
        <label class="form-label small fw-semibold text-secondary mb-0" for="partnerAccountSelect">
            Linked Welcome Bihar Account (Wallet)
        </label>
        <span id="partnerAccountMatchBadge" class="badge bg-light text-secondary border" style="font-size: 0.68rem;">
            <?= count($pickerUsers) ?> loaded
        </span>
    </div>

    <div class="input-group input-group-sm mb-1.5">
        <span class="input-group-text bg-white text-muted"><i class="bi bi-search"></i></span>
        <input type="text"
               id="partnerAccountSearchInput"
               class="form-control form-control-sm"
               placeholder="Search Name, Mobile, Email, Center ya ID..."
               autocomplete="off">
        <button type="button" id="partnerAccountSearchClear" class="btn btn-outline-secondary d-none" title="Clear search">
            <i class="bi bi-x-lg"></i>
        </button>
    </div>

    <select name="user_id" id="partnerAccountSelect" class="form-select form-select-sm">
        <option value="0">Admin / Portal Account (No Retailer Wallet Debit)</option>
        <?php foreach ($pickerUsers as $u): ?>
            <option value="<?= (int)$u['id'] ?>">
                <?= e((string)$u['name']) ?><?= !empty($u['mobile']) ? ' · ' . e((string)$u['mobile']) : '' ?> (<?= e((string)$u['role']) ?> · ₹<?= number_format((float)$u['balance'], 2) ?>)
            </option>
        <?php endforeach; ?>
    </select>

    <div id="partnerAccountSearchHint" class="text-muted mt-1" style="font-size: 0.72rem;">
        Retailer/Distributor select karne par submit par unke wallet se fee kategi aur reject par automatically refund hogi.
    </div>
</div>

<script>
(function () {
    const searchInput = document.getElementById('partnerAccountSearchInput');
    const clearBtn = document.getElementById('partnerAccountSearchClear');
    const selectEl = document.getElementById('partnerAccountSelect');
    const matchBadge = document.getElementById('partnerAccountMatchBadge');
    const hintEl = document.getElementById('partnerAccountSearchHint');
    if (!searchInput || !selectEl) return;

    const initialUsers = <?= $pickerInitialJson ?: '[]' ?>;
    const defaultHint = hintEl ? hintEl.textContent : '';
    let activeAbort = null;
    let debounceTimer = null;

    function formatLabel(u) {
        const mob = u.mobile ? (' · ' + u.mobile) : '';
        const bal = Number(u.balance || 0).toFixed(2);
        return u.name + mob + ' (' + (u.role || 'USER') + ' · ₹' + bal + ')';
    }

    function renderOptions(list, isFiltered, queryText) {
        const prevSelected = selectEl.value;
        selectEl.innerHTML = '';

        if (!isFiltered) {
            const adminOpt = document.createElement('option');
            adminOpt.value = '0';
            adminOpt.textContent = 'Admin / Portal Account (No Retailer Wallet Debit)';
            selectEl.appendChild(adminOpt);
        }

        if (isFiltered && list.length === 0) {
            const emptyOpt = document.createElement('option');
            emptyOpt.value = '0';
            emptyOpt.textContent = 'No user matched "' + queryText + '" (Defaults to Admin/Portal)';
            selectEl.appendChild(emptyOpt);
            if (matchBadge) {
                matchBadge.className = 'badge bg-danger-subtle text-danger border';
                matchBadge.textContent = '0 found';
            }
            if (hintEl) {
                hintEl.textContent = 'Koi active user nahi mila — doosra naam ya mobile number try karein.';
            }
            return;
        }

        list.forEach((u) => {
            const opt = document.createElement('option');
            opt.value = String(u.id);
            opt.textContent = formatLabel(u);
            selectEl.appendChild(opt);
        });

        if (isFiltered) {
            // Auto-select exact ID/prevSelected if present, otherwise pick first match for speed
            const stillPresent = list.some((u) => String(u.id) === prevSelected);
            selectEl.value = stillPresent ? prevSelected : String(list[0].id);

            const picked = list.find((u) => String(u.id) === selectEl.value) || list[0];
            if (matchBadge) {
                matchBadge.className = 'badge bg-success-subtle text-success border border-success-subtle';
                matchBadge.textContent = list.length + ' match' + (list.length > 1 ? 'es' : '');
            }
            if (hintEl && picked) {
                hintEl.textContent = 'Selected: ' + formatLabel(picked);
            }
        } else {
            if (prevSelected && Array.from(selectEl.options).some((o) => o.value === prevSelected)) {
                selectEl.value = prevSelected;
            }
            if (matchBadge) {
                matchBadge.className = 'badge bg-light text-secondary border';
                matchBadge.textContent = list.length + ' loaded';
            }
            if (hintEl) {
                hintEl.textContent = defaultHint;
            }
        }
    }

    function localFilter(q) {
        const lq = q.toLowerCase();
        return initialUsers.filter((u) => {
            return (u.name && u.name.toLowerCase().includes(lq))
                || (u.mobile && u.mobile.toLowerCase().includes(lq))
                || (u.email && u.email.toLowerCase().includes(lq))
                || (u.center_name && u.center_name.toLowerCase().includes(lq))
                || String(u.id) === lq;
        });
    }

    async function fetchRemoteUsers(q) {
        if (activeAbort) activeAbort.abort();
        activeAbort = new AbortController();
        try {
            const resp = await fetch('/admin/partner-api/search-users?q=' + encodeURIComponent(q), {
                headers: { 'Accept': 'application/json' },
                signal: activeAbort.signal
            });
            const data = await resp.json();
            if (data && data.success && Array.isArray(data.users) && searchInput.value.trim() === q) {
                renderOptions(data.users, true, q);
            }
        } catch (err) {
            // Ignore aborts; local filter remains active
        }
    }

    searchInput.addEventListener('input', function () {
        const q = searchInput.value.trim();
        if (clearBtn) {
            clearBtn.classList.toggle('d-none', q === '');
        }
        clearTimeout(debounceTimer);

        if (q === '') {
            if (activeAbort) activeAbort.abort();
            renderOptions(initialUsers, false, '');
            return;
        }

        renderOptions(localFilter(q), true, q);
        if (q.length >= 2) {
            debounceTimer = setTimeout(() => fetchRemoteUsers(q), 200);
        }
    });

    if (clearBtn) {
        clearBtn.addEventListener('click', function () {
            searchInput.value = '';
            clearBtn.classList.add('d-none');
            if (activeAbort) activeAbort.abort();
            renderOptions(initialUsers, false, '');
            searchInput.focus();
        });
    }
})();
</script>
