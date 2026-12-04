<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Approvals — Ofijan</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background: #0f172a; color: #e2e8f0; min-height: 100vh;
        }
        .container { max-width: 1400px; margin: 0 auto; padding: 2rem; }
        .header {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 2rem; padding-bottom: 1.5rem;
            border-bottom: 1px solid #1e293b;
        }
        .header h1 {
            font-size: 1.75rem; font-weight: 700;
            background: linear-gradient(135deg, #60a5fa, #a78bfa);
            -webkit-background-clip: text; -webkit-text-fill-color: transparent;
        }
        .header .subtitle { font-size: 0.875rem; color: #94a3b8; }
        .header .nav-link {
            padding: 0.5rem 1rem; border-radius: 8px;
            background: #1e293b; border: 1px solid #334155;
            color: #94a3b8; text-decoration: none; font-size: 0.85rem;
            transition: all 0.2s;
        }
        .header .nav-link:hover { border-color: #60a5fa; color: #60a5fa; }

        /* Stats Bar */
        .stats-bar {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 1rem; margin-bottom: 2rem;
        }
        .stat-card {
            background: #1e293b; border: 1px solid #334155;
            border-radius: 10px; padding: 1rem;
            text-align: center; transition: border-color 0.2s;
        }
        .stat-card:hover { border-color: #60a5fa; }
        .stat-card .stat-value { font-size: 1.5rem; font-weight: 700; }
        .stat-card .stat-label { font-size: 0.75rem; color: #94a3b8; margin-top: 0.25rem; }
        .stat-card .stat-value.pending { color: #fbbf24; }
        .stat-card .stat-value.approved { color: #34d399; }
        .stat-card .stat-value.rejected { color: #f87171; }
        .stat-card .stat-value.total { color: #60a5fa; }

        /* Tabs */
        .tabs {
            display: flex; gap: 0.5rem; margin-bottom: 1.5rem;
            border-bottom: 1px solid #1e293b; padding-bottom: 0.75rem;
        }
        .tab-btn {
            padding: 0.5rem 1.25rem; border-radius: 8px;
            font-size: 0.875rem; font-weight: 500; cursor: pointer;
            background: transparent; color: #94a3b8; border: 1px solid transparent;
            transition: all 0.2s;
        }
        .tab-btn:hover { color: #e2e8f0; background: #1e293b; }
        .tab-btn.active { color: #60a5fa; border-color: #60a5fa; background: rgba(96, 165, 250, 0.1); }

        /* Payment Cards */
        .payments-list { display: flex; flex-direction: column; gap: 1rem; }
        .payment-card {
            background: #1e293b; border: 1px solid #334155;
            border-radius: 12px; overflow: hidden;
            transition: transform 0.2s, border-color 0.2s, opacity 0.3s;
        }
        .payment-card:hover { border-color: #475569; }
        .payment-card.removing { opacity: 0; transform: translateX(100px); }
        .payment-card.approved-anim { border-color: #34d399; }
        .payment-card.rejected-anim { border-color: #f87171; }

        .payment-body { display: grid; grid-template-columns: 1fr 2fr 1.5fr auto; gap: 1rem; padding: 1.25rem; }
        .user-section { display: flex; gap: 0.75rem; align-items: flex-start; }
        .user-avatar {
            width: 44px; height: 44px; border-radius: 50%;
            background: linear-gradient(135deg, #60a5fa, #a78bfa);
            display: flex; align-items: center; justify-content: center;
            font-weight: 700; font-size: 1.1rem; color: #fff; flex-shrink: 0;
        }
        .user-info .name { font-weight: 600; font-size: 0.95rem; }
        .user-info .email { font-size: 0.8rem; color: #94a3b8; margin-top: 0.15rem; }
        .user-info .phone { font-size: 0.8rem; color: #64748b; margin-top: 0.1rem; }
        .user-info .department { font-size: 0.75rem; color: #64748b; margin-top: 0.1rem; }

        .payment-info .plan-name { font-weight: 600; font-size: 0.95rem; }
        .payment-info .amount {
            font-size: 1.25rem; font-weight: 700; color: #34d399; margin-top: 0.15rem;
        }
        .payment-info .date { font-size: 0.8rem; color: #64748b; margin-top: 0.15rem; }
        .payment-info .transaction-id { font-size: 0.7rem; color: #475569; margin-top: 0.15rem; word-break: break-all; }

        .screenshot-section { display: flex; flex-direction: column; gap: 0.5rem; }
        .screenshot-link {
            display: inline-block; padding: 0.4rem 1rem;
            background: #1a2133; border: 1px solid #334155;
            border-radius: 6px; color: #60a5fa; text-decoration: none;
            font-size: 0.8rem; transition: background 0.2s; cursor: pointer;
        }
        .screenshot-link:hover { background: #334155; }
        .screenshot-modal {
            display: none; position: fixed; z-index: 1000; inset: 0;
            background: rgba(0,0,0,0.85);
            justify-content: center; align-items: center; cursor: pointer;
        }
        .screenshot-modal.open { display: flex; }
        .screenshot-modal img {
            max-width: 90%; max-height: 90%; border-radius: 8px; box-shadow: 0 20px 60px rgba(0,0,0,0.5);
        }

        .actions { display: flex; flex-direction: column; gap: 0.5rem; }
        .btn {
            padding: 0.5rem 1.25rem; border-radius: 8px; font-size: 0.8rem;
            font-weight: 600; border: none; cursor: pointer;
            transition: all 0.2s; white-space: nowrap;
        }
        .btn:disabled { opacity: 0.5; cursor: not-allowed; }
        .btn-approve { background: #065f46; color: #34d399; }
        .btn-approve:hover:not(:disabled) { background: #047857; color: #6ee7b7; }
        .btn-reject { background: #7f1d1d; color: #f87171; }
        .btn-reject:hover:not(:disabled) { background: #991b1b; color: #fca5a5; }

        /* Reject Modal */
        .reject-modal {
            display: none; position: fixed; z-index: 1000; inset: 0;
            background: rgba(0,0,0,0.6);
            justify-content: center; align-items: center;
        }
        .reject-modal.open { display: flex; }
        .reject-modal .modal-content {
            background: #1e293b; border: 1px solid #334155;
            border-radius: 12px; padding: 1.5rem; width: 420px; max-width: 90%;
            cursor: default; position: relative;
        }
        .reject-modal h3 { margin-bottom: 1rem; color: #f87171; }
        .reject-modal textarea {
            width: 100%; padding: 0.75rem; border-radius: 8px;
            background: #0f172a; border: 1px solid #334155;
            color: #e2e8f0; font-size: 0.875rem; resize: vertical;
            min-height: 80px; font-family: inherit;
        }
        .reject-modal textarea:focus { outline: none; border-color: #60a5fa; }
        .reject-modal .modal-actions { display: flex; gap: 0.75rem; margin-top: 1rem; justify-content: flex-end; }

        /* Toast */
        .toast-container { position: fixed; top: 1rem; right: 1rem; z-index: 2000; display: flex; flex-direction: column; gap: 0.5rem; }
        .toast {
            padding: 0.75rem 1.25rem; border-radius: 8px; font-size: 0.875rem;
            color: #fff; animation: slideIn 0.3s ease; max-width: 350px;
        }
        .toast.success { background: #065f46; border: 1px solid #34d399; }
        .toast.error { background: #7f1d1d; border: 1px solid #f87171; }
        .toast.info { background: #1e3a5f; border: 1px solid #60a5fa; }
        @keyframes slideIn { from { transform: translateX(100px); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
        @keyframes spin { to { transform: rotate(360deg); } }
        .spinner {
            width: 18px; height: 18px; border: 2px solid #334155;
            border-top-color: #60a5fa; border-radius: 50%;
            animation: spin 0.6s linear infinite; display: inline-block;
        }

        .pagination { display: flex; justify-content: center; gap: 0.5rem; margin-top: 2rem; align-items: center; }
        .page-btn {
            padding: 0.4rem 0.8rem; border-radius: 6px; font-size: 0.8rem;
            background: #1e293b; color: #94a3b8; border: 1px solid #334155;
            cursor: pointer; transition: all 0.2s;
        }
        .page-btn:hover:not(:disabled) { border-color: #60a5fa; color: #60a5fa; }
        .page-btn.active { background: #60a5fa; color: #fff; border-color: #60a5fa; }
        .page-btn:disabled { opacity: 0.4; cursor: not-allowed; }

        .empty-state {
            display: flex; flex-direction: column; align-items: center;
            justify-content: center; padding: 4rem 2rem; color: #64748b; text-align: center;
        }
        .empty-state svg { margin-bottom: 1rem; }
        .empty-state h3 { color: #94a3b8; margin-bottom: 0.5rem; }
        .empty-state p { font-size: 0.875rem; }

        .status-badge {
            display: inline-block; padding: 0.2rem 0.6rem; border-radius: 9999px;
            font-size: 0.7rem; font-weight: 600; text-transform: uppercase;
        }
        .status-badge.pending { background: rgba(251, 191, 36, 0.15); color: #fbbf24; }
        .status-badge.approved { background: rgba(52, 211, 153, 0.15); color: #34d399; }
        .status-badge.rejected { background: rgba(248, 113, 113, 0.15); color: #f87171; }

        .loading-overlay {
            display: none; position: fixed; inset: 0; background: rgba(15,23,42,0.5);
            z-index: 3000; justify-content: center; align-items: center;
        }
        .loading-overlay.open { display: flex; }
        .loading-overlay .spinner { width: 36px; height: 36px; border-width: 3px; }

        @media (max-width: 768px) {
            .container { padding: 1rem; }
            .payment-body { grid-template-columns: 1fr; }
            .actions { flex-direction: row; }
            .stats-bar { grid-template-columns: repeat(2, 1fr); }
        }
    </style>
</head>
<body>

<div class="container">
    <div class="header">
        <div>
            <h1>Payment Approvals</h1>
            <div class="subtitle">Review and approve/reject subscription payment proofs</div>
        </div>
        <div style="display:flex;gap:0.75rem;align-items:center;">
            <span class="subtitle" id="lastUpdated">Just now</span>
            <button class="header nav-link" onclick="refreshAll()">↻ Refresh</button>
            <a href="/admin/revenue" class="nav-link">📊 Revenue Dashboard</a>
        </div>
    </div>

    <!-- Stats Bar -->
    <div class="stats-bar" id="statsBar">
        <div class="stat-card"><div class="stat-value pending" id="statPending">—</div><div class="stat-label">Pending</div></div>
        <div class="stat-card"><div class="stat-value approved" id="statApproved">—</div><div class="stat-label">Approved</div></div>
        <div class="stat-card"><div class="stat-value rejected" id="statRejected">—</div><div class="stat-label">Rejected</div></div>
        <div class="stat-card"><div class="stat-value total" id="statTotal">—</div><div class="stat-label">Total</div></div>
    </div>

    <!-- Tabs -->
    <div class="tabs">
        <button class="tab-btn active" data-status="pending" onclick="switchTab('pending')">⏳ Pending</button>
        <button class="tab-btn" data-status="approved" onclick="switchTab('approved')">✅ Approved</button>
        <button class="tab-btn" data-status="rejected" onclick="switchTab('rejected')">❌ Rejected</button>
        <button class="tab-btn" data-status="" onclick="switchTab('')">📋 All</button>
    </div>

    <!-- Payments List -->
    <div id="paymentsList" class="payments-list">
        <div class="empty-state" id="loadingIndicator">
            <div class="spinner" style="width:36px;height:36px;border-width:3px;margin-bottom:1rem;"></div>
            <h3>Loading payments...</h3>
        </div>
    </div>

    <!-- Pagination -->
    <div id="pagination" class="pagination"></div>
</div>

<!-- Screenshot Modal -->
<div class="screenshot-modal" id="screenshotModal" onclick="closeScreenshot()">
    <img id="screenshotImage" src="" alt="Payment Proof Screenshot">
</div>

<!-- Reject Modal -->
<div class="reject-modal" id="rejectModal" onclick="handleRejectBackdrop(event)">
    <div class="modal-content" onclick="event.stopPropagation()">
        <h3>Reject Payment</h3>
        <textarea id="rejectReason" placeholder="Reason for rejection (optional)..."></textarea>
        <div class="modal-actions">
            <button class="btn" style="background:#334155;color:#94a3b8;" onclick="closeRejectModal()">Cancel</button>
            <button class="btn btn-reject" id="confirmRejectBtn" onclick="confirmReject()">Reject Payment</button>
        </div>
    </div>
</div>

<!-- Loading Overlay -->
<div class="loading-overlay" id="loadingOverlay"><div class="spinner"></div></div>

<!-- Toast Container -->
<div class="toast-container" id="toastContainer"></div>

<script>
    // ── State ──────────────────────────────────────────────────────────
    let currentStatus = 'pending';
    let currentPage = 1;
    let totalPages = 1;
    let rejectPaymentId = null;
    let csrfToken = '';

    // Get CSRF token from cookie
    function getCsrfToken() {
        const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
        return match ? decodeURIComponent(match[1]) : '';
    }

    function refreshCsrf() {
        csrfToken = getCsrfToken();
    }

    // ── Utility ────────────────────────────────────────────────────────
    function showLoading(show) {
        document.getElementById('loadingOverlay').classList.toggle('open', show);
    }

    // ── Load Payments ──────────────────────────────────────────────────
    async function loadPayments(status = currentStatus, page = 1) {
        const list = document.getElementById('paymentsList');
        refreshCsrf();

        try {
            list.innerHTML = `<div class="empty-state"><div class="spinner" style="width:36px;height:36px;border-width:3px;margin-bottom:1rem;"></div><h3>Loading payments...</h3></div>`;

            const params = new URLSearchParams({ status, page });
            const res = await fetch(`/admin/payments/data?${params}`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });

            if (!res.ok) throw new Error(`HTTP ${res.status}`);
            const json = await res.json();
            if (!json.success) throw new Error(json.message || 'API error');

            const payments = json.data || [];
            const meta = json.meta || {};

            currentPage = meta.current_page || page;
            totalPages = meta.last_page || 1;

            // Update stats
            await loadStats();

            if (payments.length === 0) {
                const statusLabel = status ? status : 'all';
                list.innerHTML = `<div class="empty-state">
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M12 2v4M12 18v4M4.93 4.93l2.83 2.83M16.24 16.24l2.83 2.83M2 12h4M18 12h4M4.93 19.07l2.83-2.83M16.24 7.76l2.83-2.83"/></svg>
                    <h3>No ${statusLabel} payments found</h3>
                    <p>${status === 'pending' ? 'All caught up! No pending payments to review.' : 'No payments match this filter.'}</p>
                </div>`;
            } else {
                list.innerHTML = '';
                payments.forEach(p => list.appendChild(createPaymentCard(p)));
            }

            renderPagination();
            document.getElementById('lastUpdated').textContent = new Date().toLocaleTimeString();

        } catch (err) {
            console.error('Load error:', err);
            list.innerHTML = `<div class="empty-state">
                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#f87171" stroke-width="1.5"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                <h3 style="color:#f87171;">Failed to load payments</h3>
                <p>${err.message}</p>
                <button class="btn btn-view" style="margin-top:1rem;background:#1e3a5f;color:#60a5fa;padding:0.5rem 1.25rem;border:none;border-radius:8px;font-size:0.8rem;font-weight:600;cursor:pointer;" onclick="loadPayments()">Retry</button>
            </div>`;
        }
    }

    async function loadStats() {
        try {
            const res = await fetch('/admin/payments/data?page=1', {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin',
            });
            if (!res.ok) return;
            const allJson = await res.json();
            const meta = allJson.meta || {};
            const total = meta.total || 0;

            // For per-status counts, we use dedicated queries via the data endpoint
            const statuses = ['pending', 'approved', 'rejected'];
            const counts = { total };

            for (const s of statuses) {
                const r = await fetch(`/admin/payments/data?status=${s}&page=1`, {
                    headers: { 'Accept': 'application/json' },
                    credentials: 'same-origin',
                });
                if (r.ok) {
                    const j = await r.json();
                    counts[s] = (j.meta || {}).total || 0;
                } else {
                    counts[s] = 0;
                }
            }

            document.getElementById('statPending').textContent = counts.pending ?? 0;
            document.getElementById('statApproved').textContent = counts.approved ?? 0;
            document.getElementById('statRejected').textContent = counts.rejected ?? 0;
            document.getElementById('statTotal').textContent = counts.total;
        } catch (e) {
            // silent — stats aren't critical
        }
    }

    // ── Create Payment Card (safe: uses textContent via escapeHtml) ────
    function createPaymentCard(p) {
        const card = document.createElement('div');
        card.className = 'payment-card';
        card.dataset.id = p.id;

        const user = p.user || {};
        const plan = p.plan || {};
        const statusClass = p.status === 'pending' ? 'pending' : p.status === 'approved' ? 'approved' : 'rejected';
        const initial = (user.name || '?')[0].toUpperCase();
        const screenshotUrl = p.screenshot_url || null;
        const isPending = p.status === 'pending';

        // XSS-safe: all user-controlled values are set via textContent (not innerHTML)
        const rawName = user.name || 'Unknown User';
        const rawEmail = user.email || '—';
        const rawPhone = user.phone_number || '—';
        const rawPlan = plan.name || p.plan_name || 'Premium Plan';
        const safeAmount = (p.amount || 0).toLocaleString('en-US', { minimumFractionDigits: 2 });
        const safeDate = p.created_at ? new Date(p.created_at).toLocaleDateString() : '—';
        const rawStatus = p.status || 'unknown';
        const rawNotes = p.notes || '';
        const rawTransactionId = p.transaction_id || '';

        const statusBadge = `<span class="status-badge ${statusClass}">${rawStatus}</span>`;
        const notesHtml = rawNotes ? `<br><span style="font-size:0.7rem;color:#94a3b8;">${rawNotes}</span>` : '';

        card.innerHTML = `
            <div class="payment-body">
                <div class="user-section">
                    <div class="user-avatar">${initial}</div>
                    <div class="user-info">
                        <div class="name"></div>
                        <div class="email"></div>
                        <div class="phone"></div>
                    </div>
                </div>
                <div class="payment-info">
                    <div class="plan-name"></div>
                    <div class="amount"></div>
                    <div class="date"></div>
                    <div style="margin-top:0.35rem;">${statusBadge}</div>
                    <div class="transaction-id"></div>
                </div>
                <div class="screenshot-section">
                    ${screenshotUrl
                        ? `<button class="screenshot-link" data-action="screenshot">📷 View Proof</button>`
                        : `<span style="color:#64748b;font-size:0.8rem;">No proof uploaded</span>`
                    }
                </div>
                <div class="actions">
                    ${isPending ? `
                        <button class="btn btn-approve" data-action="approve">✅ Approve</button>
                        <button class="btn btn-reject" data-action="reject">❌ Reject</button>
                    ` : `
                        <span style="color:#64748b;font-size:0.8rem;text-align:center;">
                            ${p.status === 'approved' ? '✅ Approved' : '❌ Rejected'}
                            ${notesHtml}
                        </span>
                    `}
                </div>
            </div>
        `;

        // Set textContent for user-controlled fields to prevent XSS
        const nameEl = card.querySelector('.user-info .name');
        const emailEl = card.querySelector('.user-info .email');
        const phoneEl = card.querySelector('.user-info .phone');
        const planEl = card.querySelector('.payment-info .plan-name');
        const amountEl = card.querySelector('.payment-info .amount');
        const dateEl = card.querySelector('.payment-info .date');
        const txEl = card.querySelector('.payment-info .transaction-id');

        if (nameEl) nameEl.textContent = rawName;
        if (emailEl) emailEl.textContent = rawEmail;
        if (phoneEl) phoneEl.textContent = rawPhone;
        if (planEl) planEl.textContent = rawPlan;
        if (amountEl) amountEl.textContent = `ETB ${safeAmount}`;
        if (dateEl) dateEl.textContent = `Submitted: ${safeDate}`;
        if (txEl) txEl.textContent = rawTransactionId ? `Ref: ${rawTransactionId}` : '';

        // Event delegation for buttons inside this card
        card.querySelector('[data-action="screenshot"]')?.addEventListener('click', () => openScreenshot(screenshotUrl));
        card.querySelector('[data-action="approve"]')?.addEventListener('click', () => approvePayment(p.id));
        card.querySelector('[data-action="reject"]')?.addEventListener('click', () => openRejectModal(p.id));

        return card;
    }

    // ── Tab Switching ──────────────────────────────────────────────────
    function switchTab(status) {
        currentStatus = status;
        document.querySelectorAll('.tab-btn').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.status === status);
        });
        currentPage = 1;
        loadPayments(status, 1);
    }

    // ── Pagination ─────────────────────────────────────────────────────
    function renderPagination() {
        const container = document.getElementById('pagination');
        if (totalPages <= 1) { container.innerHTML = ''; return; }
        let html = '';
        html += `<button class="page-btn" onclick="goToPage(${currentPage - 1})" ${currentPage <= 1 ? 'disabled' : ''}>‹ Prev</button>`;
        for (let i = Math.max(1, currentPage - 2); i <= Math.min(totalPages, currentPage + 2); i++) {
            html += `<button class="page-btn ${i === currentPage ? 'active' : ''}" onclick="goToPage(${i})">${i}</button>`;
        }
        html += `<button class="page-btn" onclick="goToPage(${currentPage + 1})" ${currentPage >= totalPages ? 'disabled' : ''}>Next ›</button>`;
        container.innerHTML = html;
    }

    function goToPage(page) {
        if (page < 1 || page > totalPages) return;
        loadPayments(currentStatus, page);
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    // ── Approve ────────────────────────────────────────────────────────
    async function approvePayment(id) {
        showLoading(true);
        try {
            refreshCsrf();
            const res = await fetch(`/admin/payments/${id}/approve`, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': csrfToken,
                },
                credentials: 'same-origin',
            });

            if (!res.ok) {
                const errData = await res.json().catch(() => ({}));
                throw new Error(errData.message || `HTTP ${res.status}`);
            }
            const json = await res.json();
            if (!json.success) throw new Error(json.message || 'Approval failed');

            showToast('Payment approved! Premium activated for user.', 'success');

            // Animate the card and reload
            const card = document.querySelector(`.payment-card[data-id="${id}"]`);
            if (card) {
                card.classList.add('approved-anim', 'removing');
                setTimeout(() => loadPayments(currentStatus, currentPage), 400);
            } else {
                setTimeout(() => loadPayments(currentStatus, currentPage), 400);
            }
        } catch (err) {
            showToast('Failed to approve: ' + err.message, 'error');
        } finally {
            showLoading(false);
        }
    }

    // ── Reject ─────────────────────────────────────────────────────────
    function openRejectModal(id) {
        rejectPaymentId = id;
        document.getElementById('rejectReason').value = '';
        document.getElementById('rejectModal').classList.add('open');
    }

    function closeRejectModal() {
        rejectPaymentId = null;
        document.getElementById('rejectModal').classList.remove('open');
    }

    function handleRejectBackdrop(event) {
        if (event.target === document.getElementById('rejectModal')) {
            closeRejectModal();
        }
    }

    async function confirmReject() {
        if (!rejectPaymentId) return;
        const btn = document.getElementById('confirmRejectBtn');
        btn.disabled = true;
        showLoading(true);

        try {
            refreshCsrf();
            const reason = document.getElementById('rejectReason').value.trim();

            const res = await fetch(`/admin/payments/${rejectPaymentId}/reject`, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': csrfToken,
                },
                credentials: 'same-origin',
                body: JSON.stringify({ notes: reason || undefined }),
            });

            if (!res.ok) {
                const errData = await res.json().catch(() => ({}));
                throw new Error(errData.message || `HTTP ${res.status}`);
            }
            const json = await res.json();
            if (!json.success) throw new Error(json.message || 'Rejection failed');

            showToast('Payment rejected.', 'success');
            closeRejectModal();

            const card = document.querySelector(`.payment-card[data-id="${rejectPaymentId}"]`);
            if (card) {
                card.classList.add('rejected-anim', 'removing');
                setTimeout(() => loadPayments(currentStatus, currentPage), 400);
            } else {
                setTimeout(() => loadPayments(currentStatus, currentPage), 400);
            }
        } catch (err) {
            showToast('Failed to reject: ' + err.message, 'error');
        } finally {
            btn.disabled = false;
            showLoading(false);
        }
    }

    // ── Screenshot Viewer ──────────────────────────────────────────────
    function openScreenshot(url) {
        const modal = document.getElementById('screenshotModal');
        const img = document.getElementById('screenshotImage');
        img.src = url;
        modal.classList.add('open');
    }

    function closeScreenshot() {
        document.getElementById('screenshotModal').classList.remove('open');
    }

    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') { closeScreenshot(); closeRejectModal(); }
    });

    // ── Refresh ────────────────────────────────────────────────────────
    function refreshAll() {
        loadPayments(currentStatus, currentPage);
        loadStats();
    }

    // ── Toast ──────────────────────────────────────────────────────────
    function showToast(message, type = 'info') {
        const container = document.getElementById('toastContainer');
        const toast = document.createElement('div');
        toast.className = `toast ${type}`;
        toast.textContent = message;
        container.appendChild(toast);
        setTimeout(() => {
            toast.style.opacity = '0';
            toast.style.transition = 'opacity 0.3s';
            setTimeout(() => toast.remove(), 300);
        }, 4000);
    }

    // ── Auto-refresh every 30 seconds ──────────────────────────────────
    setInterval(() => {
        loadStats();
        loadPayments(currentStatus, currentPage);
    }, 30000);

    // ── Init ───────────────────────────────────────────────────────────
    document.addEventListener('DOMContentLoaded', () => {
        refreshCsrf();
        loadPayments('pending', 1);
    });
</script>
</body>
</html>
