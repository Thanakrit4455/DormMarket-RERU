<!-- Google Fonts: Prompt & Sarabun -->
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Prompt:wght@400;500;600;700&family=Sarabun:wght@400;500;600;700&display=swap" rel="stylesheet">

<script>
(function () {
    const savedTheme = localStorage.getItem('dm_theme') || 'light';
    document.documentElement.setAttribute('data-theme', savedTheme);
})();
</script>

<style>
:root {
    --dm-bg: #f1f5f9;
    --dm-surface: #ffffff;
    --dm-surface-alt: #f8fafc;
    --dm-border: #e2e8f0;
    --dm-text: #0f172a;
    --dm-muted: #64748b;
    --dm-primary: #2563eb;
    --dm-primary-hover: #1d4ed8;
    --dm-shadow: 0 8px 24px rgba(15, 23, 42, 0.06);
    --dm-shadow-hover: 0 18px 36px rgba(37, 99, 235, 0.14);
}

[data-theme="dark"] {
    --dm-bg: #0b1120;
    --dm-surface: #111827;
    --dm-surface-alt: #1e293b;
    --dm-border: #1f2937;
    --dm-text: #f1f5f9;
    --dm-muted: #94a3b8;
    --dm-primary: #3b82f6;
    --dm-primary-hover: #60a5fa;
    --dm-shadow: 0 10px 28px rgba(0, 0, 0, 0.45);
    --dm-shadow-hover: 0 18px 38px rgba(59, 130, 246, 0.22);
}

body {
    font-family: 'Sarabun', sans-serif;
    background-color: var(--dm-bg) !important;
    color: var(--dm-text) !important;
    transition: background-color 0.28s ease, color 0.28s ease;
}

h1, h2, h3, h4, h5, h6, .navbar-brand, .btn {
    font-family: 'Prompt', sans-serif;
}

.navbar-custom {
    background: rgba(15, 23, 42, 0.94);
    backdrop-filter: blur(12px);
    border-bottom: 1px solid rgba(255, 255, 255, 0.08);
}

.theme-toggle-btn {
    background: rgba(255, 255, 255, 0.1);
    border: 1px solid rgba(255, 255, 255, 0.2);
    color: #f8fafc;
    border-radius: 999px;
    padding: 0.32rem 0.85rem;
    font-size: 0.82rem;
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    cursor: pointer;
    transition: all 0.2s ease;
}
.theme-toggle-btn:hover {
    background: rgba(255, 255, 255, 0.2);
    transform: translateY(-1px);
}

.surface-card, .card {
    background-color: var(--dm-surface) !important;
    border: 1px solid var(--dm-border) !important;
    color: var(--dm-text) !important;
    box-shadow: var(--dm-shadow);
    transition: background-color 0.28s ease, border-color 0.28s ease, transform 0.22s ease, box-shadow 0.22s ease;
}

.text-muted {
    color: var(--dm-muted) !important;
}

.text-dark {
    color: var(--dm-text) !important;
}

.bg-light, .bg-body-tertiary {
    background-color: var(--dm-surface-alt) !important;
}

.form-control, .form-select {
    background-color: var(--dm-surface-alt) !important;
    border-color: var(--dm-border) !important;
    color: var(--dm-text) !important;
}
.form-control::placeholder {
    color: var(--dm-muted) !important;
    opacity: 0.75;
}
.form-control:focus, .form-select:focus {
    border-color: var(--dm-primary) !important;
    box-shadow: 0 0 0 0.2rem rgba(59, 130, 246, 0.2) !important;
}

.table {
    color: var(--dm-text) !important;
    --bs-table-bg: transparent;
    --bs-table-hover-bg: rgba(59, 130, 246, 0.08);
    border-color: var(--dm-border) !important;
}
.table-light {
    --bs-table-bg: var(--dm-surface-alt);
    --bs-table-color: var(--dm-text);
}

.list-group-item {
    background-color: var(--dm-surface) !important;
    color: var(--dm-text) !important;
    border-color: var(--dm-border) !important;
}
</style>

<script>
function toggleColorTheme() {
    const current = document.documentElement.getAttribute('data-theme') || 'light';
    const next = current === 'dark' ? 'light' : 'dark';
    document.documentElement.setAttribute('data-theme', next);
    localStorage.setItem('dm_theme', next);
    updateThemeButtonUI();
}

function updateThemeButtonUI() {
    const current = document.documentElement.getAttribute('data-theme') || 'light';
    const iconEl = document.getElementById('theme-icon');
    const textEl = document.getElementById('theme-label');
    if (iconEl) iconEl.textContent = current === 'dark' ? '☀️' : '🌙';
    if (textEl) textEl.textContent = current === 'dark' ? 'โหมดสว่าง' : 'โหมดมืด';
}

document.addEventListener('DOMContentLoaded', updateThemeButtonUI);
</script>