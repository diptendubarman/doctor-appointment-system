<?php

/**
 * Shared page markup for the admin, doctor and patient areas.
 * Uses the existing CSS classes so the look of the app is unchanged.
 */

function page_start(string $title, string $extraStyle = '', array $stylesheets = ['animations', 'main', 'admin']): void
{
    echo '<!DOCTYPE html>
<html lang="en-IN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">';
    foreach (array_merge($stylesheets, ['responsive']) as $sheet) {
        $stylesheetPath = __DIR__ . '/../../public/css/' . $sheet . '.css';
        $version = is_file($stylesheetPath) ? (string) filemtime($stylesheetPath) : '1';
        echo "\n    " . '<link rel="stylesheet" href="../css/' . h($sheet) . '.css?v=' . h($version) . '">';
    }
    echo '
    <title>' . h($title) . ' | ' . h(APP_NAME) . '</title>
    <style>
        .popup .add-new-form button, .popup form.inline{ display:inline; }
        ' . $extraStyle . '
    </style>
</head>
<body>
';
}

function page_end(): void
{
    // On small screens data tables are shown as cards (see css/responsive.css).
    // Each cell gets its column name as data-label, and its content is wrapped
    // so the label and the value can sit side by side.
    echo <<<'HTML'

<script id="app-script">
// Global search: how long to wait after the last keystroke before searching (milliseconds).
var SEARCH_DEBOUNCE_MS = 300;

/** Run fn only once the calls have stopped for `wait` ms. */
function debounce(fn, wait) {
    var timer = null;
    return function () {
        var args = arguments, self = this;
        clearTimeout(timer);
        timer = setTimeout(function () { fn.apply(self, args); }, wait);
    };
}

function labelDataTables(root) {
    root.querySelectorAll('table.data-table').forEach(function (table) {
        var labels = Array.prototype.map.call(
            table.querySelectorAll(':scope > thead th'),
            function (th) { return th.textContent.trim(); }
        );
        table.querySelectorAll(':scope > tbody > tr').forEach(function (row) {
            Array.prototype.forEach.call(row.children, function (cell, i) {
                if (cell.hasAttribute('colspan')) {
                    cell.classList.add('cell-empty');
                    return;
                }
                if (cell.querySelector('button')) {
                    cell.classList.add('cell-actions');
                    return;
                }
                cell.setAttribute('data-label', labels[i] || '');
                var value = document.createElement('span');
                value.className = 'cell-value';
                while (cell.firstChild) value.appendChild(cell.firstChild);
                value.innerHTML = value.innerHTML.replace(/^(\s|&nbsp;)+/, '');
                cell.appendChild(value);
            });
        });
    });
}
labelDataTables(document);

// Global search: live suggestions under the top bar's search box.
(function () {
    var form = document.querySelector('.global-search');
    if (!form) return;
    var input = form.querySelector('.gs-input');
    var panel = form.querySelector('.gs-panel');
    var controller = null, active = -1, links = [];

    function close() {
        panel.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        active = -1;
    }

    function highlight(i) {
        links.forEach(function (a, n) { a.classList.toggle('is-active', n === i); });
        active = i;
        if (links[i]) links[i].scrollIntoView({ block: 'nearest' });
    }

    function render(groups, q) {
        panel.textContent = '';
        links = [];
        groups.forEach(function (group) {
            var heading = document.createElement('div');
            heading.className = 'gs-group';
            heading.textContent = group.label;
            panel.appendChild(heading);
            group.items.forEach(function (item) {
                var a = document.createElement('a');
                a.className = 'gs-item';
                a.href = item.url;
                a.setAttribute('role', 'option');
                var t = document.createElement('span');
                t.className = 'gs-title';
                t.textContent = item.title;
                var s = document.createElement('span');
                s.className = 'gs-sub';
                s.textContent = item.sub;
                a.appendChild(t);
                a.appendChild(s);
                panel.appendChild(a);
                links.push(a);
            });
        });
        var all = document.createElement('a');
        all.className = 'gs-item gs-all';
        all.href = 'search.php?q=' + encodeURIComponent(q);
        all.textContent = links.length ? 'See all results for "' + q + '"' : 'No matches for "' + q + '"';
        panel.appendChild(all);
        links.push(all);
        panel.hidden = false;
        input.setAttribute('aria-expanded', 'true');
        active = -1;
    }

    function lookup() {
        var q = input.value.trim();
        if (q.length < 1) { close(); return; }
        if (controller) controller.abort();
        controller = new AbortController();
        fetch('../search-suggest.php?q=' + encodeURIComponent(q), { credentials: 'same-origin', signal: controller.signal })
            .then(function (r) { return r.ok ? r.json() : { groups: [] }; })
            .then(function (data) { if (input.value.trim() === q) render(data.groups || [], q); })
            .catch(function () {});
    }

    input.addEventListener('input', debounce(lookup, SEARCH_DEBOUNCE_MS));
    input.addEventListener('focus', function () { if (input.value.trim()) lookup(); });
    input.addEventListener('keydown', function (e) {
        if (panel.hidden) return;
        if (e.key === 'ArrowDown') { e.preventDefault(); highlight(Math.min(active + 1, links.length - 1)); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); highlight(Math.max(active - 1, 0)); }
        else if (e.key === 'Enter' && links[active]) { e.preventDefault(); window.location.href = links[active].href; }
        else if (e.key === 'Escape') { close(); }
    });
    document.addEventListener('click', function (e) { if (!form.contains(e.target)) close(); });
})();

// Popups open and close in place (no page reload), with a short transition.
// Links like "?action=view&id=3" fetch the page, take its popup and show it;
// close links, Cancel/No/OK, Esc, the back button and a backdrop click close it.
(function () {
    var CLOSE_FALLBACK_MS = 300;

    function cleanUrl() {
        var url = new URL(window.location.href);
        ['action', 'id'].forEach(function (k) { url.searchParams.delete(k); });
        return url.pathname + url.search;
    }

    function currentOverlay() {
        return document.querySelector('.overlay:not(.is-closing)');
    }

    function focusPopup(overlay) {
        var target = overlay.querySelector('.popup-body input:not([type=hidden]), .popup-body select, .popup-footer .btn, .close');
        if (target) target.focus({ preventScroll: true });
    }

    function closePopup(overlay, updateUrl) {
        if (!overlay || overlay.classList.contains('is-closing')) return;
        overlay.classList.add('is-closing');
        var done = false;
        function remove() {
            if (done) return;
            done = true;
            overlay.remove();
        }
        overlay.addEventListener('animationend', function (e) { if (e.target === overlay) remove(); });
        setTimeout(remove, CLOSE_FALLBACK_MS);
        if (updateUrl) history.replaceState(null, '', cleanUrl());
    }

    function openPopup(url) {
        fetch(url, { credentials: 'same-origin' })
            .then(function (r) { return r.text(); })
            .then(function (html) {
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var overlay = doc.getElementById('popup1');
                if (!overlay) { window.location.href = url; return; }

                // Scripts that belong to the popup sit between it and the app script.
                var scripts = [];
                for (var n = overlay.nextElementSibling; n && n.id !== 'app-script'; n = n.nextElementSibling) {
                    if (n.tagName === 'SCRIPT') scripts.push(n.textContent);
                }

                var old = currentOverlay();
                if (old) old.remove();
                var suggestions = document.querySelector('.gs-panel');
                if (suggestions) suggestions.hidden = true;
                var node = document.importNode(overlay, true);
                document.body.appendChild(node);
                scripts.forEach(function (code) {
                    var s = document.createElement('script');
                    s.textContent = code;
                    document.body.appendChild(s);
                });
                labelDataTables(node);
                history.pushState({ popup: true }, '', url);
                focusPopup(node);
            })
            .catch(function () { window.location.href = url; });
    }

    document.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;

        // Click on the dimmed backdrop closes popups that are not forms.
        if (e.target.classList && e.target.classList.contains('overlay') && !e.target.querySelector('form.popup-form')) {
            closePopup(e.target, true);
            return;
        }

        var link = e.target.closest('a[href]');
        if (!link || link.target) return;
        var url = new URL(link.href, window.location.href);
        if (url.origin !== window.location.origin || url.pathname !== window.location.pathname) return;

        var overlay = link.closest('.overlay');
        if (overlay && !url.searchParams.has('action')) {
            // Close, Cancel, No, OK: back to the page as it is.
            e.preventDefault();
            closePopup(overlay, true);
        } else if (url.searchParams.has('action')) {
            e.preventDefault();
            openPopup(url.pathname + url.search);
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !(e.target.closest && e.target.closest('.global-search'))) {
            closePopup(currentOverlay(), true);
        }
    });

    window.addEventListener('popstate', function () {
        var hasAction = new URL(window.location.href).searchParams.has('action');
        var overlay = currentOverlay();
        if (!hasAction && overlay) {
            closePopup(overlay, false);
        } else if (hasAction) {
            openPopup(window.location.pathname + window.location.search);
        }
    });

    var initial = currentOverlay();
    if (initial) focusPopup(initial);
})();
</script>
</body>
</html>

HTML;
}

/** Sidebar menu definitions: [file, icon class, label]. */
function menu_items(string $role): array
{
    switch ($role) {
        case ROLE_ADMIN:
            return [
                ['index.php', 'dashbord', 'Dashboard'],
                ['today.php', 'schedule', "Today's Overview"],
                ['payments.php', 'appoinment', 'Payments'],
                ['doctors.php', 'doctor', 'Doctors'],
                ['schedule.php', 'schedule', 'Schedule'],
                ['appointment.php', 'appoinment', 'Appointments'],
                ['patient.php', 'patient', 'Patients'],
            ];
        case ROLE_DOCTOR:
            return [
                ['index.php', 'dashbord', 'Dashboard'],
                ['today.php', 'schedule', "Today's Overview"],
                ['appointment.php', 'appoinment', 'My Appointments'],
                ['schedule.php', 'session', 'My Sessions'],
                ['patient.php', 'patient', 'My Patients'],
                ['settings.php', 'settings', 'Settings'],
            ];
        case ROLE_PATIENT:
            return [
                ['index.php', 'home', 'Home'],
                ['doctors.php', 'doctor', 'All Doctors'],
                ['schedule.php', 'session', 'Scheduled Sessions'],
                ['appointment.php', 'appoinment', 'My Bookings'],
                ['settings.php', 'settings', 'Settings'],
            ];
    }
    return [];
}

/** Opens the page container and prints the sidebar. Close with layout_end(). */
function layout_start(string $role, string $activeFile, array $account, string $title = '', string $query = ''): void
{
    $activeLabel = $title;
    foreach (menu_items($role) as [$file,, $label]) {
        if ($file === $activeFile && $title === '') {
            $activeLabel = $label;
        }
    }

    // On phones and tablets the sidebar is hidden behind a menu button in this top bar.
    echo '<div class="container app-shell">
        <header class="app-header">
        <div class="app-brand-area">
            <button type="button" class="nav-toggle-btn" aria-label="Open menu" aria-expanded="false" aria-controls="app-menu"><span></span><span></span><span></span></button>
            <a class="app-brand" href="index.php" aria-label="' . h(APP_NAME) . ' home">
                <img src="../img/logo.svg" alt="" width="38" height="38">
                <span>' . h(APP_NAME) . '</span>
            </a>
        </div>' . top_bar_row($role, $activeLabel, $query, $account) . '
        </header>
        <div class="nav-backdrop"></div>
        <aside class="menu" id="app-menu" aria-label="Main navigation">
            <div class="sidebar-brand">
                <a class="app-brand" href="index.php" aria-label="' . h(APP_NAME) . ' home">
                    <img src="../img/logo.svg" alt="" width="32" height="32">
                    <span>' . h(APP_NAME) . '</span>
                </a>
            </div>
            <table class="menu-container" border="0">';

    foreach (menu_items($role) as [$file, $icon, $label]) {
        $active = $file === $activeFile;
        $itemClass = 'sidebar-menu-link menu-btn menu-icon-' . $icon . ($active ? ' menu-active menu-icon-' . $icon . '-active' : '');
        $aClass = 'non-style-link-menu' . ($active ? ' non-style-link-menu-active' : '');
        echo '
                <tr class="menu-row">
                    <td class="sidebar-menu-cell">
                        <a href="' . $file . '" class="' . $itemClass . ' ' . $aClass . '"' . ($active ? ' aria-current="page"' : '') . '><span class="menu-text">' . h($label) . '</span></a>
                    </td>
                </tr>';
    }

    echo '
            </table>
        </aside>
        <script>
            (function () {
                var body = document.body;
                var button = document.querySelector(".nav-toggle-btn");
                function setOpen(open) {
                    body.classList.toggle("nav-open", open);
                    button.setAttribute("aria-expanded", open ? "true" : "false");
                    button.setAttribute("aria-label", open ? "Close menu" : "Open menu");
                    if (open) document.querySelector(".profile-dropdown").open = false;
                }
                button.addEventListener("click", function () { setOpen(!body.classList.contains("nav-open")); });
                document.querySelector(".nav-backdrop").addEventListener("click", function () { setOpen(false); });
                document.addEventListener("keydown", function (e) { if (e.key === "Escape") { setOpen(false); } });

                var profile = document.querySelector(".profile-dropdown");
                document.addEventListener("click", function (e) {
                    if (!profile.contains(e.target)) profile.open = false;
                });
                document.addEventListener("keydown", function (e) {
                    if (e.key === "Escape" && profile.open) {
                        profile.open = false;
                        profile.querySelector("summary").focus();
                    }
                });
                profile.addEventListener("focusout", function (e) {
                    if (!profile.contains(e.relatedTarget)) profile.open = false;
                });
                if (window.ResizeObserver) {
                    new ResizeObserver(function (entries) {
                        document.querySelector(".app-shell").style.setProperty("--app-header-height", entries[0].target.offsetHeight + "px");
                    }).observe(document.querySelector(".app-header"));
                }
            })();
        </script>';
}

function layout_end(): void
{
    echo "\n    </div>\n";
}

/**
 * The page's top bar: title, global search, date and account dropdown.
 * Rendered by layout_start above the sidebar and main content.
 */
function top_bar_row(string $role, string $title, string $query = '', array $account = []): string
{
    return '<div class="top-bar-row">
                <div class="top-bar">
                    <h1 class="page-title">' . h($title) . '</h1>
                    <form class="global-search" action="search.php" method="get" role="search">
                        <input type="search" name="q" class="input-text gs-input" value="' . h($query) . '"
                            placeholder="' . h(search_placeholder($role)) . '" autocomplete="off"
                            aria-label="Search" aria-autocomplete="list" aria-expanded="false" aria-controls="gs-panel">
                        <div class="gs-panel" id="gs-panel" role="listbox" hidden></div>
                    </form>
                    <div class="top-date">
                        <div>
                            <p class="today-label">Today\'s Date</p>
                            <p class="today-date">' . h(fmt_date(today())) . '</p>
                        </div>
                        <span class="date-icon"><img src="../img/calendar.svg" alt=""></span>
                    </div>
                    <details class="profile-dropdown">
                        <summary class="profile-toggle" aria-label="Open profile menu">
                            <img src="../img/user.png" alt="" width="36" height="36">
                            <svg class="profile-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                        </summary>
                        <div class="profile-panel">
                            <div class="profile-identity">
                                <p class="profile-name">' . h($account['name'] ?? '') . '</p>
                                <p class="profile-email">' . h($account['email'] ?? '') . '</p>
                            </div>
                            <a class="profile-menu-item" href="../logout.php">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 5H5v14h4M13 8l4 4-4 4M9 12h12"/></svg>
                                Logout
                            </a>
                        </div>
                    </details>
                </div>
        </div>';
}

/**
 * One row with the page's filters on the left and its actions on the right.
 *
 * $filters: ['type' => 'search'|'date'|'select', 'name', 'label', 'value', 'placeholder', 'options' (HTML), 'all' (first option)]
 * $actions: ['label', 'href', 'icon' => image file in img/icons/, 'primary' => bool]
 */
function toolbar_row(array $filters, array $actions = []): string
{
    $html = '<tr class="toolbar-row"><td colspan="4"><div class="toolbar">';

    if ($filters) {
        $active = false;
        $html .= '<form class="toolbar-filters" method="get" action="">';
        foreach ($filters as $f) {
            $name = h($f['name']);
            $value = (string) ($f['value'] ?? '');
            $active = $active || $value !== '';
            $html .= '<label class="tb-field tb-' . h($f['type']) . '"><span class="tb-label">' . h($f['label']) . '</span>';
            switch ($f['type']) {
                case 'select':
                    $html .= '<select name="' . $name . '" class="box"><option value="">' . h($f['all'] ?? 'All') . '</option>' . $f['options'] . '</select>';
                    break;
                case 'date':
                    $html .= '<input type="date" name="' . $name . '" class="input-text" value="' . h($value) . '">';
                    break;
                default:
                    $html .= '<input type="search" name="' . $name . '" class="input-text" value="' . h($value) . '" placeholder="' . h($f['placeholder'] ?? '') . '">';
            }
            $html .= '</label>';
        }
        $html .= '<div class="tb-buttons"><button type="submit" class="btn btn-primary-soft button-icon btn-filter">Filter</button>';
        if ($active) {
            $html .= '<a href="?" class="btn tb-reset">Reset</a>';
        }
        $html .= '</div></form>';
    }

    if ($actions) {
        $html .= '<div class="toolbar-actions">';
        foreach ($actions as $a) {
            $primary = $a['primary'] ?? false;
            $icon = $a['icon'] ?? ($primary ? 'add.svg' : '');
            $html .= '<a href="' . h($a['href']) . '" class="btn tb-action ' . ($primary ? 'btn-primary' : 'btn-primary-soft') . ($icon ? ' button-icon button-icon-mask' : '') . '"'
                . ($icon ? ' style="--action-icon: url(\'../img/icons/' . h($icon) . '\')"' : '') . '>' . h($a['label']) . '</a>';
        }
        $html .= '</div>';
    }

    return $html . '</div></td></tr>';
}

/**
 * "Showing 26-50 of 312" with Previous / Next links under a list. Keeps the
 * page's filters in the links; prints nothing when everything fits on one page.
 */
function pagination_bar(array $pager): string
{
    if ($pager['pages'] <= 1) {
        return '';
    }
    $query = array_filter($_GET, fn($v, $k) => is_string($v) && $v !== '' && !in_array($k, ['page', 'action', 'id'], true), ARRAY_FILTER_USE_BOTH);
    $link = function (int $page, string $label, string $rel) use ($query, $pager): string {
        if ($page < 1 || $page > $pager['pages']) {
            return '<span class="btn pager-btn is-disabled" aria-disabled="true">' . $label . '</span>';
        }
        $href = '?' . http_build_query($query + ['page' => $page]);
        return '<a class="btn btn-primary-soft pager-btn" rel="' . $rel . '" href="' . h($href) . '">' . $label . '</a>';
    };
    $from = $pager['offset'] + 1;
    $to = min($pager['offset'] + $pager['limit'], $pager['total']);

    return '<nav class="pager" aria-label="Pages">
        <p class="pager-info">Showing <b>' . number_format($from) . '–' . number_format($to) . '</b> of <b>' . number_format($pager['total']) . '</b></p>
        <div class="pager-links">'
            . $link($pager['page'] - 1, '&larr; Previous', 'prev')
            . '<span class="pager-page">Page ' . number_format($pager['page']) . ' of ' . number_format($pager['pages']) . '</span>'
            . $link($pager['page'] + 1, 'Next &rarr;', 'next') . '
        </div>
    </nav>';
}

/** Table row shown when a list is empty. */
function empty_row(int $colspan, string $message, string $href, string $buttonText): string
{
    return '<tr>
        <td colspan="' . $colspan . '">
            <br><br><br><br>
            <center>
                <img src="../img/notfound.svg" width="25%" alt="">
                <br>
                <p class="heading-main12" style="margin-left: 45px;font-size:20px;color:rgb(49, 49, 49)">' . h($message) . '</p>
                <a class="non-style-link" href="' . h($href) . '"><button class="login-btn btn-primary-soft btn" style="display: flex;justify-content: center;align-items: center;margin-left:20px;">&nbsp; ' . h($buttonText) . ' &nbsp;</button></a>
            </center>
            <br><br><br><br>
        </td>
    </tr>';
}

/**
 * Popups share one frame: a header (title + close), a body that scrolls as a whole,
 * and an optional footer for buttons.
 * $size: 'sm' (messages, confirmations), 'md' (forms, details) or 'lg' (wide content).
 */
function popup_open(string $closeHref, string $title, string $size = 'md', string $subtitle = ''): string
{
    return '<div id="popup1" class="overlay">
        <div class="popup popup-' . h($size) . '" role="dialog" aria-modal="true" aria-labelledby="popup-title">
            ' . popup_header($closeHref, $title, $subtitle) . '
            <div class="popup-body">';
}

/** Close the body, add the footer (if any) and close the popup. */
function popup_close(string $footerHtml = ''): string
{
    return '
            </div>' . ($footerHtml !== '' ? '
            <div class="popup-footer">' . $footerHtml . '</div>' : '') . '
        </div>
    </div>';
}

function popup_header(string $closeHref, string $title, string $subtitle = ''): string
{
    return '<div class="popup-header">
                <div>
                    <h2 id="popup-title">' . h($title) . '</h2>' . ($subtitle !== '' ? '
                    <p class="popup-subtitle">' . h($subtitle) . '</p>' : '') . '
                </div>
                <a class="close" href="' . h($closeHref) . '" aria-label="Close">&times;</a>
            </div>';
}

/**
 * A popup that is a POST form: header, fields, then Cancel + submit in the footer.
 * Put the fields between popup_form_open() and popup_form_close().
 */
function popup_form_open(string $closeHref, string $title, string $action, ?string $error, string $size = 'md', string $subtitle = ''): string
{
    return '<div id="popup1" class="overlay">
        <div class="popup popup-' . h($size) . '" role="dialog" aria-modal="true" aria-labelledby="popup-title">
            <form action="' . h($action) . '" method="POST" class="popup-form">
            ' . popup_header($closeHref, $title, $subtitle) . '
            <div class="popup-body">
                ' . csrf_field() . popup_alert($error);
}

function popup_form_close(string $closeHref, string $submitLabel): string
{
    return '
            </div>
            <div class="popup-footer">
                <a href="' . h($closeHref) . '" class="btn btn-primary-soft">Cancel</a>
                <button type="submit" class="btn btn-primary">' . h($submitLabel) . '</button>
            </div>
            </form>
        </div>
    </div>';
}

/** Error message at the top of a popup form. */
function popup_alert(?string $message): string
{
    if ($message === null || $message === '') {
        return '';
    }
    return '<div class="form-alert" role="alert">' . h($message) . '</div>';
}

/** Simple message popup with an OK button. $bodyHtml must already be escaped. */
function popup_message(string $title, string $bodyHtml, string $okHref): string
{
    $footer = '<a href="' . h($okHref) . '" class="btn btn-primary">OK</a>';
    if ($bodyHtml === '') {
        // Title only: no empty body between the header and the OK button.
        return '<div id="popup1" class="overlay">
        <div class="popup popup-sm popup-no-body" role="dialog" aria-modal="true" aria-labelledby="popup-title">
            ' . popup_header($okHref, $title) . '
            <div class="popup-footer">' . $footer . '</div>
        </div>
    </div>';
    }
    return popup_open($okHref, $title, 'sm') . '<div class="popup-text">' . $bodyHtml . '</div>' . popup_close($footer);
}

/**
 * Confirmation popup whose "Yes" button POSTs to $actionUrl with a CSRF token.
 * $bodyHtml must already be escaped.
 */
function popup_confirm(string $title, string $bodyHtml, string $actionUrl, array $hidden, string $cancelHref, string $submitLabel = 'Yes'): string
{
    $fields = csrf_field();
    foreach ($hidden as $name => $value) {
        $fields .= '<input type="hidden" name="' . h($name) . '" value="' . h($value) . '">';
    }
    return popup_open($cancelHref, $title, 'sm')
        . '<div class="popup-text">' . $bodyHtml . '</div>'
        . popup_close(
            '<a href="' . h($cancelHref) . '" class="btn btn-primary-soft">No</a>
                <form action="' . h($actionUrl) . '" method="post" class="inline">' . $fields . '
                    <button type="submit" class="btn btn-danger">' . h($submitLabel) . '</button>
                </form>'
        );
}

/** Red error line used inside forms. */
function form_error(?string $message): string
{
    if ($message === null || $message === '') {
        return '<label class="form-label">&nbsp;</label>';
    }
    return '<label class="form-label" style="color:rgb(255, 62, 62);text-align:center;">' . h($message) . '</label>';
}

/** One label + value pair in a details popup; wrap rows in <dl class="detail-list">. */
function detail_row(string $label, string $valueHtml): string
{
    return '<div class="detail-row"><dt>' . h($label) . '</dt><dd>' . ($valueHtml !== '' ? $valueHtml : '—') . '</dd></div>';
}

/**
 * One label + input in a popup form; wrap rows in <div class="form-grid">.
 * $half puts two fields side by side on wider screens. $inputHtml is raw HTML.
 */
function form_row(string $label, string $inputHtml, string $for = '', bool $half = false, string $hint = ''): string
{
    return '<div class="field' . ($half ? ' field-half' : '') . '">
                    <label class="field-label"' . ($for !== '' ? ' for="' . h($for) . '"' : '') . '>' . h($label) . '</label>
                    ' . $inputHtml . ($hint !== '' ? '<small class="field-hint">' . h($hint) . '</small>' : '') . '
                </div>';
}

/** HTML attribute pattern for Indian mobile numbers (10 digits, optional +91/0 prefix). */
const MOBILE_PATTERN = '(\+91[\-\s]?|0)?[6-9][0-9]{4}[\-\s]?[0-9]{5}';
const MOBILE_HINT = 'Enter a 10-digit Indian mobile number, e.g. 98765 43210';
const AADHAAR_PATTERN = '[2-9][0-9]{3}\s?[0-9]{4}\s?[0-9]{4}';
