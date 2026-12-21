(function () {
    "use strict";

    var C = window.SCFWC_CONFIG || {};
    var app = document.getElementById("scfwc-app");
    var pageTitle = document.getElementById("scfwc-page-title");
    var toastRegion = document.getElementById("scfwc-toast-region");
    var modalBackdrop = document.getElementById("scfwc-modal-backdrop");
    var modalContent = document.getElementById("scfwc-modal-content");
    var modalClose = document.getElementById("scfwc-modal-close");

    if (!app || !C.restRoot) return;

    var titles = {
        dashboard: "Dashboard",
        orders: "Orders",
        "order-detail": "Order Details",
        products: "Products",
        "product-edit": C.itemId ? "Edit Product" : "Add Product",
        inventory: "Inventory",
        customers: "Customers",
        "customer-detail": "Customer Details",
        analytics: "Analytics",
        logs: "Audit Logs",
        profile: "My Profile"
    };

    function esc(value) {
        return String(value == null ? "" : value)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }

    function attr(value) {
        return esc(value);
    }

    function slug(value) {
        return String(value || "")
            .toLowerCase()
            .trim()
            .replace(/[^a-z0-9]+/g, "-")
            .replace(/^-+|-+$/g, "");
    }

    function apiUrl(path, params) {
        var url = new URL(String(path || "").replace(/^\//, ""), C.restRoot);
        Object.keys(params || {}).forEach(function (key) {
            var value = params[key];
            if (value !== "" && value != null) url.searchParams.set(key, value);
        });
        return url.toString();
    }

    async function api(path, options) {
        options = options || {};
        var isForm = options.body instanceof FormData;
        var headers = Object.assign({ "X-WP-Nonce": C.nonce }, options.headers || {});
        if (options.body && !isForm && typeof options.body !== "string") {
            headers["Content-Type"] = "application/json";
            options.body = JSON.stringify(options.body);
        }
        var response = await fetch(apiUrl(path, options.params), {
            method: options.method || "GET",
            credentials: "same-origin",
            headers: headers,
            body: options.body,
            signal: options.signal
        });
        var data;
        try {
            data = await response.json();
        } catch (error) {
            data = { message: "The server returned an unreadable response." };
        }
        if (!response.ok) {
            var err = new Error(data && data.message ? data.message : "The request could not be completed.");
            err.data = data;
            err.status = response.status;
            throw err;
        }
        return data;
    }

    function setTitle(title) {
        if (pageTitle) pageTitle.textContent = title || "Store Manager";
        document.title = (title || "Store Manager") + " — Store Console";
    }

    function dashboardBase() {
        var base = String(C.dashboardUrl || "/store-login/");
        return C.plainPermalinks ? base : base.replace(/\/?$/, "/");
    }

    function routeUrl(section, id) {
        var base = dashboardBase();
        if (!section || section === "dashboard") return base;
        if (C.plainPermalinks) {
            var url = new URL(base, window.location.origin);
            var area = section;
            if (section === "product-new" || (section === "products" && id)) area = "product-edit";
            else if (section === "orders" && id) area = "order-detail";
            else if (section === "customers" && id) area = "customer-detail";
            url.searchParams.set("scfwc_section", area);
            if (id) url.searchParams.set("scfwc_item_id", Number(id));
            return url.toString();
        }
        if (section === "product-new") return base + "products/new/";
        if (section === "products" && id) return base + "products/" + Number(id) + "/";
        if (section === "orders" && id) return base + "orders/" + Number(id) + "/";
        if (section === "customers" && id) return base + "customers/" + Number(id) + "/";
        return base + section + "/";
    }

    function loading(message) {
        return '<div class="scfwc-page-loading"><span></span><p>' + esc(message || "Loading…") + "</p></div>";
    }

    function emptyState(title, text, actionHtml) {
        return '<div class="scfwc-empty-state"><div class="scfwc-empty-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16v13H4z"></path><path d="M8 3h8l2 4H6z"></path><path d="M9 12h6"></path></svg></div><h3>' + esc(title) + '</h3><p>' + esc(text) + '</p>' + (actionHtml || "") + "</div>";
    }

    function errorState(error, retryId) {
        return '<div class="scfwc-error-state"><div class="scfwc-error-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 7v6"></path><path d="M12 17h.01"></path></svg></div><h3>Something went wrong</h3><p>' + esc(error && error.message ? error.message : "The requested data could not be loaded.") + '</p>' + (retryId ? '<button type="button" class="scfwc-btn scfwc-btn-primary" id="' + attr(retryId) + '">Try Again</button>' : "") + "</div>";
    }

    function toast(type, message, title) {
        if (!toastRegion) return;
        var node = document.createElement("div");
        node.className = "scfwc-toast is-" + (type || "info");
        node.setAttribute("role", type === "error" ? "alert" : "status");
        node.innerHTML = '<div class="scfwc-toast-icon" aria-hidden="true"></div><div class="scfwc-toast-copy"><strong>' + esc(title || (type === "error" ? "Action failed" : type === "success" ? "Saved" : "Notice")) + '</strong><p>' + esc(message) + '</p></div><button type="button" class="scfwc-toast-close" aria-label="Close notification"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12"></path><path d="M18 6 6 18"></path></svg></button>';
        toastRegion.appendChild(node);
        var close = node.querySelector(".scfwc-toast-close");
        close.addEventListener("click", function () { node.remove(); });
        if (type !== "error") window.setTimeout(function () { if (node.isConnected) node.remove(); }, 6000);
    }

    function closeModal() {
        if (!modalBackdrop) return;
        modalBackdrop.hidden = true;
        modalContent.innerHTML = "";
        document.body.classList.remove("scfwc-modal-open");
    }

    function confirmAction(options) {
        options = options || {};
        return new Promise(function (resolve) {
            if (!modalBackdrop || !modalContent) {
                resolve(window.confirm(options.message || "Are you sure?"));
                return;
            }
            modalContent.innerHTML = '<div class="scfwc-confirm"><div class="scfwc-confirm-icon ' + (options.danger ? "is-danger" : "") + '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 2 21h20z"></path><path d="M12 9v5"></path><path d="M12 18h.01"></path></svg></div><h2 id="scfwc-modal-title">' + esc(options.title || "Confirm action") + '</h2><p>' + esc(options.message || "Please confirm this action.") + '</p><div class="scfwc-confirm-actions"><button type="button" class="scfwc-btn scfwc-btn-secondary" data-confirm="cancel">Cancel</button><button type="button" class="scfwc-btn ' + (options.danger ? "scfwc-btn-danger" : "scfwc-btn-primary") + '" data-confirm="yes">' + esc(options.confirmLabel || "Confirm") + "</button></div></div>";
            modalBackdrop.hidden = false;
            document.body.classList.add("scfwc-modal-open");
            var done = function (answer) {
                closeModal();
                resolve(answer);
            };
            modalContent.querySelector('[data-confirm="cancel"]').addEventListener("click", function () { done(false); });
            modalContent.querySelector('[data-confirm="yes"]').addEventListener("click", function () { done(true); });
        });
    }

    if (modalClose) modalClose.addEventListener("click", closeModal);
    if (modalBackdrop) modalBackdrop.addEventListener("click", function (event) { if (event.target === modalBackdrop) closeModal(); });
    document.addEventListener("keydown", function (event) { if (event.key === "Escape" && modalBackdrop && !modalBackdrop.hidden) closeModal(); });

    function statusBadge(status, label) {
        var safe = slug(status || "unknown");
        return '<span class="scfwc-status-badge is-' + attr(safe) + '"><i></i>' + esc(label || status || "Unknown") + "</span>";
    }

    function imageCell(image, fallback) {
        if (image && image.thumbnail) return '<img class="scfwc-table-thumb" src="' + attr(image.thumbnail) + '" alt="">';
        return '<span class="scfwc-table-thumb scfwc-thumb-fallback">' + esc(String(fallback || "P").slice(0, 1).toUpperCase()) + "</span>";
    }

    function paginationHtml(page, totalPages) {
        page = Number(page || 1);
        totalPages = Number(totalPages || 0);
        if (totalPages <= 1) return "";
        var start = Math.max(1, page - 2);
        var end = Math.min(totalPages, start + 4);
        start = Math.max(1, end - 4);
        var html = '<nav class="scfwc-pagination" aria-label="Pagination"><button type="button" data-page="' + (page - 1) + '" ' + (page <= 1 ? "disabled" : "") + ' aria-label="Previous page"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5"></path><path d="m11 18-6-6 6-6"></path></svg></button>';
        for (var i = start; i <= end; i++) html += '<button type="button" data-page="' + i + '" class="' + (i === page ? "is-active" : "") + '" ' + (i === page ? 'aria-current="page"' : "") + ">" + i + "</button>";
        html += '<button type="button" data-page="' + (page + 1) + '" ' + (page >= totalPages ? "disabled" : "") + ' aria-label="Next page"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14"></path><path d="m13 6 6 6-6 6"></path></svg></button></nav>';
        return html;
    }

    function attachPagination(container, callback) {
        if (!container) return;
        container.querySelectorAll(".scfwc-pagination button[data-page]").forEach(function (button) {
            button.addEventListener("click", function () {
                if (button.disabled) return;
                callback(Number(button.dataset.page || 1));
            });
        });
    }

    function renderBars(series, key) {
        if (!Array.isArray(series) || !series.length) return emptyState("No chart data", "There is no activity for this date range.");
        var max = Math.max.apply(null, series.map(function (row) { return Number(row[key] || 0); }).concat([1]));
        return '<div class="scfwc-bar-chart" role="img" aria-label="Revenue chart">' + series.map(function (row) {
            var value = Number(row[key] || 0);
            var height = Math.max(3, Math.round((value / max) * 100));
            return '<div class="scfwc-bar-column" title="' + attr((row.label || row.date) + ": " + (row.formatted || row.revenue_formatted || value)) + '"><span style="height:' + height + '%"></span><small>' + esc(row.label || "") + "</small></div>";
        }).join("") + "</div>";
    }

    function initShell() {
        var shell = document.getElementById("scfwc-shell");
        var sidebar = document.getElementById("scfwc-sidebar");
        var backdrop = document.getElementById("scfwc-mobile-backdrop");
        var open = document.getElementById("scfwc-menu-toggle");
        var close = document.getElementById("scfwc-sidebar-close");
        function openMenu() { shell.classList.add("is-menu-open"); document.body.classList.add("scfwc-menu-open"); }
        function closeMenu() { shell.classList.remove("is-menu-open"); document.body.classList.remove("scfwc-menu-open"); }
        if (open) open.addEventListener("click", openMenu);
        if (close) close.addEventListener("click", closeMenu);
        if (backdrop) backdrop.addEventListener("click", closeMenu);
        if (sidebar) sidebar.querySelectorAll("a").forEach(function (link) { link.addEventListener("click", closeMenu); });
    }

    async function renderDashboard() {
        setTitle("Dashboard");
        app.innerHTML = loading("Loading dashboard…");
        try {
            var data = await api("dashboard");
            var m = data.metrics || {};
            app.innerHTML = '<section class="scfwc-page-head"><div><span>STORE OVERVIEW</span><h2>Welcome back, ' + esc(C.user && C.user.displayName ? C.user.displayName : "Store Manager") + '</h2><p>Here is what is happening across Store Console right now.</p></div><div class="scfwc-head-actions"><a class="scfwc-btn scfwc-btn-secondary" href="' + attr(C.shopUrl || "/shop/") + '" target="_blank" rel="noopener">View Store</a>' + (C.permissions.create_products ? '<a class="scfwc-btn scfwc-btn-primary" href="' + attr(routeUrl("product-new")) + '">Add Product</a>' : "") + '</div></section>' +
                (C.permissions.analytics ? '<section class="scfwc-metric-grid">' +
                metricCard("Revenue — 30 days", m.revenue && m.revenue.formatted, "revenue") +
                metricCard("Paid Orders — 30 days", m.orders, "orders") +
                metricCard("Processing Orders", m.processing, "processing") +
                metricCard("Average Order Value", m.average_order && m.average_order.formatted, "average") +
                '</section>' : '') +
                (C.permissions.analytics ? '<section class="scfwc-dashboard-grid"><article class="scfwc-panel scfwc-panel-wide"><div class="scfwc-panel-head"><div><span>LAST 30 DAYS</span><h3>Revenue Overview</h3></div><a href="' + attr(routeUrl("analytics")) + '">View Analytics</a></div>' + renderBars(data.chart || [], "amount") + '</article></section>' : '') +
                (C.permissions.inventory ? '<section class="scfwc-dashboard-grid"><article class="scfwc-panel"><div class="scfwc-panel-head"><div><span>ATTENTION</span><h3>Low Stock</h3></div><a href="' + attr(routeUrl("inventory")) + '">Inventory</a></div>' + renderLowStock(data.low_stock || []) + '</article></section>' : '') +
                (C.permissions.view_orders ? '<section class="scfwc-panel"><div class="scfwc-panel-head"><div><span>RECENT ACTIVITY</span><h3>Latest Orders</h3></div><a href="' + attr(routeUrl("orders")) + '">View All Orders</a></div>' + renderOrderTable(data.recent_orders || [], true) + '</section>' : '');
        } catch (error) {
            app.innerHTML = errorState(error, "scfwc-retry-dashboard");
            var retry = document.getElementById("scfwc-retry-dashboard");
            if (retry) retry.addEventListener("click", renderDashboard);
        }
    }

    function metricCard(label, value, type) {
        var icons = {
            revenue: '<path d="M4 19V5"></path><path d="M4 19h16"></path><path d="m7 15 4-5 3 3 5-7"></path>',
            orders: '<path d="M6 3h12v18H6z"></path><path d="M9 8h6"></path><path d="M9 12h6"></path><path d="M9 16h4"></path>',
            processing: '<circle cx="12" cy="12" r="9"></circle><path d="M12 7v5l3 2"></path>',
            average: '<path d="M4 7h16v10H4z"></path><path d="M8 12h8"></path><circle cx="8" cy="12" r="1"></circle><circle cx="16" cy="12" r="1"></circle>'
        };
        return '<article class="scfwc-metric-card"><div class="scfwc-metric-icon"><svg viewBox="0 0 24 24" aria-hidden="true">' + (icons[type] || icons.orders) + '</svg></div><span>' + esc(label) + '</span><strong>' + esc(value == null ? "—" : value) + "</strong></article>";
    }

    function renderLowStock(items) {
        if (!items.length) return '<div class="scfwc-compact-empty"><strong>Stock looks healthy</strong><p>No low-stock products were found.</p></div>';
        return '<div class="scfwc-stock-list">' + items.map(function (item) {
            return '<a href="' + attr(item.dashboard_url) + '"><span class="scfwc-stock-media">' + imageCell(item.image, item.name) + '</span><span class="scfwc-stock-copy"><strong>' + esc(item.name) + '</strong><small>' + esc(item.sku || "No SKU") + '</small></span><span class="scfwc-stock-count">' + esc(item.stock_quantity == null ? item.stock_status : item.stock_quantity) + "</span></a>";
        }).join("") + "</div>";
    }

    function renderOrderTable(items, compact) {
        if (!items.length) return emptyState("No orders yet", "Orders will appear here when customers begin checking out.");
        return '<div class="scfwc-table-wrap"><table class="scfwc-table"><thead><tr><th>Order</th><th>Customer</th><th>Status</th><th>Date</th><th class="is-right">Total</th><th class="is-right is-actions">Actions</th></tr></thead><tbody>' + items.map(function (order) {
            return '<tr><td><a class="scfwc-table-primary" href="' + attr(order.dashboard_url) + '">#' + esc(order.number) + '</a><small>' + esc(order.item_count + (order.item_count === 1 ? " item" : " items")) + '</small></td><td><strong>' + esc(order.customer) + '</strong><small>' + esc(order.email || "") + '</small></td><td>' + statusBadge(order.status, order.status_label) + '</td><td><span>' + esc(order.date_display) + '</span></td><td class="is-right"><strong>' + esc(order.total_formatted) + '</strong></td><td class="is-right is-actions"><a class="scfwc-btn scfwc-btn-secondary scfwc-btn-sm scfwc-btn-view-details" href="' + attr(order.dashboard_url) + '">View Details</a></td></tr>';
        }).join("") + "</tbody></table></div>";
    }

    async function renderOrders() {
        setTitle("Orders");
        app.innerHTML = '<section class="scfwc-page-head"><div><span>ORDER OPERATIONS</span><h2>Orders</h2><p>Search, review and process customer orders without entering wp-admin.</p></div></section><section class="scfwc-panel"><div class="scfwc-toolbar"><div class="scfwc-search-field"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-4-4"></path></svg><input id="scfwc-order-search" type="search" placeholder="Search order, customer or email"></div><select id="scfwc-order-status"><option value="all">All statuses</option></select><button id="scfwc-order-refresh" class="scfwc-btn scfwc-btn-secondary" type="button">Refresh</button></div><div id="scfwc-order-list">' + loading("Loading orders…") + "</div></section>";
        var search = document.getElementById("scfwc-order-search");
        var status = document.getElementById("scfwc-order-status");
        var list = document.getElementById("scfwc-order-list");
        var timer;
        async function load(page) {
            list.innerHTML = loading("Loading orders…");
            try {
                var data = await api("orders", { params: { page: page || 1, per_page: 20, status: status.value, search: search.value.trim() } });
                if (status.options.length === 1 && data.statuses) {
                    Object.keys(data.statuses).forEach(function (key) { status.insertAdjacentHTML("beforeend", '<option value="' + attr(key) + '">' + esc(data.statuses[key]) + "</option>"); });
                }
                if (!data.items.length) {
                    list.innerHTML = emptyState("No matching orders", "Try a different search term or status filter.");
                    return;
                }
                list.innerHTML = '<div class="scfwc-list-summary"><strong>' + esc(data.total) + '</strong><span>orders found</span></div>' + renderOrderTable(data.items) + paginationHtml(data.page, data.total_pages);
                attachPagination(list, load);
            } catch (error) {
                list.innerHTML = errorState(error, "scfwc-retry-orders");
                var retry = document.getElementById("scfwc-retry-orders");
                if (retry) retry.addEventListener("click", function () { load(1); });
            }
        }
        search.addEventListener("input", function () { clearTimeout(timer); timer = setTimeout(function () { load(1); }, 350); });
        status.addEventListener("change", function () { load(1); });
        document.getElementById("scfwc-order-refresh").addEventListener("click", function () { load(1); });
        load(1);
    }

    async function renderOrderDetail(id) {
        setTitle("Order Details");
        app.innerHTML = loading("Loading order…");
        try {
            var data = await api("orders/" + Number(id));
            var order = data.summary;
            setTitle("Order #" + order.number);
            app.innerHTML = '<section class="scfwc-page-head"><div><a class="scfwc-back-link" href="' + attr(routeUrl("orders")) + '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5"></path><path d="m11 18-6-6 6-6"></path></svg>Back to Orders</a><span>ORDER #' + esc(order.number) + '</span><h2>' + esc(order.customer) + '</h2><p>Placed ' + esc(order.date_display) + ' · ' + esc(order.item_count) + (order.item_count === 1 ? " item" : " items") + '</p></div><div class="scfwc-head-actions"><button class="scfwc-btn scfwc-btn-secondary" type="button" id="scfwc-print-order">Print</button><a class="scfwc-btn scfwc-btn-primary" href="' + attr(routeUrl("orders")) + '">All Orders</a></div></section>' +
                '<section class="scfwc-order-summary-grid">' +
                '<article><span>Status</span>' + statusBadge(order.status, order.status_label) + '</article>' +
                '<article><span>Total</span><strong>' + esc(order.total_formatted) + '</strong></article>' +
                '<article><span>Payment</span><strong>' + esc(order.payment_method || "—") + '</strong></article>' +
                '<article><span>Delivery</span><strong>' + esc(order.shipping_method || "—") + '</strong></article>' +
                '</section>' +
                '<section class="scfwc-detail-grid"><div class="scfwc-detail-main">' +
                renderOrderItems(data.items || [], data.totals || []) +
                renderOrderOperations(data) +
                renderOrderNotes(data.notes || []) +
                '</div><aside class="scfwc-detail-side">' +
                renderAddressCard("Billing Details", data.billing || {}, "billing") +
                renderAddressCard("Delivery Details", data.shipping || {}, "shipping") +
                renderRefunds(data) +
                '</aside></section>';

            document.getElementById("scfwc-print-order").addEventListener("click", function () { window.print(); });
            attachOrderOperations(id, data);
            attachRefundForm(id, data);
        } catch (error) {
            app.innerHTML = errorState(error, "scfwc-retry-order");
            var retry = document.getElementById("scfwc-retry-order");
            if (retry) retry.addEventListener("click", function () { renderOrderDetail(id); });
        }
    }

    function renderOrderItems(items, totals) {
        var rows = items.map(function (item) {
            var meta = item.meta && item.meta.length ? '<ul class="scfwc-item-meta">' + item.meta.map(function (m) { return '<li><span>' + esc(m.key) + ':</span> ' + esc(m.value) + "</li>"; }).join("") + "</ul>" : "";
            return '<tr><td><div class="scfwc-product-cell">' + imageCell(item.image, item.name) + '<div><strong>' + esc(item.name) + '</strong><small>' + esc(item.sku || "No SKU") + '</small>' + meta + '</div></div></td><td>' + esc(item.quantity) + '</td><td class="is-right">' + esc(item.total_formatted) + "</td></tr>";
        }).join("");
        var totalRows = totals.map(function (total) { return '<tr><th colspan="2">' + esc(total.label) + '</th><td class="is-right"><strong>' + esc(total.value) + "</strong></td></tr>"; }).join("");
        return '<section class="scfwc-panel"><div class="scfwc-panel-head"><div><span>ORDER CONTENTS</span><h3>Items & Totals</h3></div></div><div class="scfwc-table-wrap"><table class="scfwc-table scfwc-order-items"><thead><tr><th>Product</th><th>Qty</th><th class="is-right">Total</th></tr></thead><tbody>' + rows + '</tbody><tfoot>' + totalRows + "</tfoot></table></div></section>";
    }

    function renderOrderOperations(data) {
        if (!C.permissions.manage_orders) return "";
        var options = Object.keys(data.statuses || {}).map(function (key) { return '<option value="' + attr(key) + '" ' + (key === data.summary.status ? "selected" : "") + '>' + esc(data.statuses[key]) + "</option>"; }).join("");
        return '<section class="scfwc-panel"><div class="scfwc-panel-head"><div><span>PROCESS ORDER</span><h3>Status, Note & Address</h3></div></div><form id="scfwc-order-update-form" class="scfwc-form"><div class="scfwc-form-grid scfwc-form-grid-2"><label><span>Order Status</span><select name="status">' + options + '</select></label><label class="scfwc-checkbox-field"><input type="checkbox" name="customer_note" value="1"><span>Send note to customer</span></label></div><label><span>Add Order Note</span><textarea name="note" rows="4" placeholder="Add a private operational note or a customer-facing update"></textarea></label><details class="scfwc-address-editor"><summary>Edit Billing Address</summary>' + addressFields(data.billing || {}, "billing") + '</details><details class="scfwc-address-editor"><summary>Edit Delivery Address</summary>' + addressFields(data.shipping || {}, "shipping") + '</details><div class="scfwc-form-actions"><button class="scfwc-btn scfwc-btn-primary" type="submit">Update Order</button></div></form></section>';
    }

    function addressFields(address, prefix) {
        var countries = C.countries || {};
        var countryOptions = Object.keys(countries).map(function (code) { return '<option value="' + attr(code) + '" ' + (code === address.country ? "selected" : "") + '>' + esc(countries[code]) + "</option>"; }).join("");
        function input(name, label, value, type) { return '<label><span>' + esc(label) + '</span><input type="' + (type || "text") + '" name="' + attr(prefix + "_" + name) + '" value="' + attr(value || "") + '"></label>'; }
        return '<div class="scfwc-form-grid scfwc-form-grid-2">' + input("first_name", "First name", address.first_name) + input("last_name", "Last name", address.last_name) + input("company", "Company", address.company) + input("phone", "Phone", address.phone) + input("email", "Email", address.email, "email") + input("address_1", "Address line 1", address.address_1) + input("address_2", "Address line 2", address.address_2) + input("city", "City", address.city) + input("state", "State / Province", address.state) + input("postcode", "Postcode", address.postcode) + '<label><span>Country</span><select name="' + attr(prefix + "_country") + '">' + countryOptions + "</select></label></div>";
    }

    function renderAddressCard(title, address, type) {
        var name = [address.first_name, address.last_name].filter(Boolean).join(" ");
        var lines = [address.company, address.address_1, address.address_2, [address.city, address.state, address.postcode].filter(Boolean).join(", "), address.country_name].filter(Boolean);
        return '<section class="scfwc-panel scfwc-address-card"><div class="scfwc-panel-head"><div><span>' + esc(type.toUpperCase()) + '</span><h3>' + esc(title) + '</h3></div></div><strong>' + esc(name || "Not provided") + '</strong><address>' + lines.map(function (line) { return esc(line); }).join("<br>") + '</address>' + (address.email ? '<a href="mailto:' + attr(address.email) + '">' + esc(address.email) + "</a>" : "") + (address.phone ? '<a href="tel:' + attr(address.phone) + '">' + esc(address.phone) + "</a>" : "") + "</section>";
    }

    function renderOrderNotes(notes) {
        return '<section class="scfwc-panel"><div class="scfwc-panel-head"><div><span>HISTORY</span><h3>Order Notes</h3></div></div>' + (notes.length ? '<div class="scfwc-timeline">' + notes.map(function (note) { return '<article><span class="scfwc-timeline-dot ' + (note.customer_note ? "is-customer" : "") + '"></span><div><strong>' + (note.customer_note ? "Customer note" : "Internal note") + '</strong><p>' + esc(note.content) + '</p><small>' + esc(note.date_display) + "</small></div></article>"; }).join("") + "</div>" : '<div class="scfwc-compact-empty"><strong>No notes yet</strong><p>Operational notes will appear here.</p></div>') + "</section>";
    }

    function renderRefunds(data) {
        var existing = data.refunds && data.refunds.length ? '<div class="scfwc-refund-list">' + data.refunds.map(function (refund) { return '<div><span><strong>' + esc(refund.amount_formatted) + '</strong><small>' + esc(refund.date_display) + '</small></span><p>' + esc(refund.reason || "No reason recorded") + "</p></div>"; }).join("") + "</div>" : '<div class="scfwc-compact-empty"><strong>No refunds</strong><p>No refund records exist for this order.</p></div>';
        var form = data.can_refund ? '<form id="scfwc-refund-form" class="scfwc-form scfwc-refund-form"><label><span>Refund Amount</span><input name="amount" type="number" min="0.01" step="0.01" max="' + attr(data.refundable_amount) + '" placeholder="' + attr(data.refundable_amount) + '"><small>Remaining: ' + esc(data.refundable_formatted) + '</small></label><label><span>Reason</span><textarea name="reason" rows="3" placeholder="Reason for refund"></textarea></label><label class="scfwc-checkbox-field"><input type="checkbox" name="refund_payment" value="1"><span>Attempt refund through payment gateway</span></label><div class="scfwc-info-note">This creates a monetary refund record. Adjust returned stock separately from Inventory when required.</div><button class="scfwc-btn scfwc-btn-danger" type="submit">Create Refund</button></form>' : "";
        return '<section class="scfwc-panel"><div class="scfwc-panel-head"><div><span>FINANCIAL</span><h3>Refunds</h3></div></div>' + existing + form + "</section>";
    }

    function gatherAddress(form, prefix) {
        var fields = ["first_name", "last_name", "company", "address_1", "address_2", "city", "state", "postcode", "country", "email", "phone"];
        var out = {};
        fields.forEach(function (field) {
            var node = form.elements[prefix + "_" + field];
            if (node) out[field] = node.value;
        });
        return out;
    }

    function attachOrderOperations(id, data) {
        var form = document.getElementById("scfwc-order-update-form");
        if (!form) return;
        form.addEventListener("submit", async function (event) {
            event.preventDefault();
            var button = form.querySelector('button[type="submit"]');
            button.disabled = true;
            button.textContent = "Saving…";
            try {
                await api("orders/" + Number(id), {
                    method: "POST",
                    body: {
                        status: form.elements.status.value,
                        note: form.elements.note.value,
                        customer_note: form.elements.customer_note.checked,
                        billing: gatherAddress(form, "billing"),
                        shipping: gatherAddress(form, "shipping")
                    }
                });
                toast("success", "The order was updated successfully.", "Order updated");
                renderOrderDetail(id);
            } catch (error) {
                toast("error", error.message, "Order update failed");
                button.disabled = false;
                button.textContent = "Update Order";
            }
        });
    }

    function attachRefundForm(id, data) {
        var form = document.getElementById("scfwc-refund-form");
        if (!form) return;
        form.addEventListener("submit", async function (event) {
            event.preventDefault();
            var amount = form.elements.amount.value;
            var confirmed = await confirmAction({
                title: "Confirm refund",
                message: "Create a refund of " + amount + " " + (data.summary.currency || C.currency) + "? A gateway refund can move real funds when supported.",
                confirmLabel: "Create Refund",
                danger: true
            });
            if (!confirmed) return;
            var button = form.querySelector('button[type="submit"]');
            button.disabled = true;
            button.textContent = "Processing…";
            try {
                await api("orders/" + Number(id) + "/refund", {
                    method: "POST",
                    body: {
                        amount: amount,
                        reason: form.elements.reason.value,
                        refund_payment: form.elements.refund_payment.checked,
                        restock_items: form.elements.restock_items.checked
                    }
                });
                toast("success", "The refund record was created.", "Refund created");
                renderOrderDetail(id);
            } catch (error) {
                toast("error", error.message, "Refund failed");
                button.disabled = false;
                button.textContent = "Create Refund";
            }
        });
    }

    async function renderProducts() {
        setTitle("Products");
        app.innerHTML = '<section class="scfwc-page-head"><div><span>CATALOG MANAGEMENT</span><h2>Products</h2><p>Create, edit and organize the WooCommerce catalog from one focused workspace.</p></div><div class="scfwc-head-actions">' + (C.permissions.create_products ? '<a class="scfwc-btn scfwc-btn-primary" href="' + attr(routeUrl("product-new")) + '">Add Product</a>' : "") + '</div></section><section class="scfwc-panel"><div class="scfwc-toolbar"><div class="scfwc-search-field"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-4-4"></path></svg><input id="scfwc-product-search" type="search" placeholder="Search product name or SKU"></div><select id="scfwc-product-status"><option value="all">All statuses</option><option value="publish">Published</option><option value="draft">Draft</option><option value="pending">Pending</option><option value="private">Private</option></select><select id="scfwc-product-type"><option value="all">All types</option><option value="simple">Simple</option><option value="variable">Variable</option></select><button id="scfwc-product-refresh" class="scfwc-btn scfwc-btn-secondary" type="button">Refresh</button></div><div id="scfwc-product-list">' + loading("Loading products…") + "</div></section>";
        var search = document.getElementById("scfwc-product-search");
        var status = document.getElementById("scfwc-product-status");
        var type = document.getElementById("scfwc-product-type");
        var list = document.getElementById("scfwc-product-list");
        var timer;

        async function load(page) {
            list.innerHTML = loading("Loading products…");
            try {
                var data = await api("products", { params: { page: page || 1, per_page: 20, status: status.value, type: type.value, search: search.value.trim() } });
                if (!data.items.length) {
                    list.innerHTML = emptyState("No matching products", "Try a different search term or add a new product.", C.permissions.create_products ? '<a class="scfwc-btn scfwc-btn-primary" href="' + attr(routeUrl("product-new")) + '">Add Product</a>' : "");
                    return;
                }
                list.innerHTML = '<div class="scfwc-list-summary"><strong>' + esc(data.total) + '</strong><span>products found</span></div><div class="scfwc-table-wrap"><table class="scfwc-table"><thead><tr><th>Product</th><th>Type</th><th>Stock</th><th>Status</th><th class="is-right">Price</th><th></th></tr></thead><tbody>' + data.items.map(function (product) {
                    var stock = product.manage_stock ? (product.stock_quantity == null ? "—" : product.stock_quantity) : product.stock_status;
                    return '<tr><td><div class="scfwc-product-cell">' + imageCell(product.image, product.name) + '<div><a class="scfwc-table-primary" href="' + attr(product.dashboard_url) + '">' + esc(product.name) + '</a><small>' + esc(product.sku || "No SKU") + (product.categories && product.categories.length ? " · " + esc(product.categories.join(", ")) : "") + '</small></div></div></td><td><span class="scfwc-type-pill">' + esc(product.type) + (product.variation_count ? " · " + product.variation_count + " variations" : "") + '</span></td><td>' + statusBadge(product.stock_status, String(stock)) + '</td><td>' + statusBadge(product.status, product.status) + '</td><td class="is-right"><strong>' + esc(product.price || "—") + '</strong></td><td class="scfwc-row-actions"><a href="' + attr(product.dashboard_url) + '" aria-label="Edit product"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m4 20 4-1 11-11-3-3L5 16z"></path><path d="m14 6 3 3"></path></svg></a>' + (C.permissions.delete_products ? '<button type="button" data-delete-product="' + product.id + '" data-product-name="' + attr(product.name) + '" aria-label="Move product to Trash"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16"></path><path d="m9 7 1-3h4l1 3"></path><path d="m6 7 1 14h10l1-14"></path><path d="M10 11v6"></path><path d="M14 11v6"></path></svg></button>' : "") + "</td></tr>";
                }).join("") + '</tbody></table></div>' + paginationHtml(data.page, data.total_pages);
                attachPagination(list, load);
                list.querySelectorAll("[data-delete-product]").forEach(function (button) {
                    button.addEventListener("click", async function () {
                        var ok = await confirmAction({ title: "Move product to Trash?", message: '"' + button.dataset.productName + '" will be removed from the storefront and moved to WordPress Trash.', confirmLabel: "Move to Trash", danger: true });
                        if (!ok) return;
                        try {
                            await api("products/" + Number(button.dataset.deleteProduct), { method: "DELETE" });
                            toast("success", "The product was moved to Trash.", "Product removed");
                            load(page || 1);
                        } catch (error) {
                            toast("error", error.message, "Delete failed");
                        }
                    });
                });
            } catch (error) {
                list.innerHTML = errorState(error, "scfwc-retry-products");
                var retry = document.getElementById("scfwc-retry-products");
                if (retry) retry.addEventListener("click", function () { load(1); });
            }
        }

        search.addEventListener("input", function () { clearTimeout(timer); timer = setTimeout(function () { load(1); }, 350); });
        status.addEventListener("change", function () { load(1); });
        type.addEventListener("change", function () { load(1); });
        document.getElementById("scfwc-product-refresh").addEventListener("click", function () { load(1); });
        load(1);
    }

    function blankProduct() {
        return {
            id: 0,
            name: "",
            type: "simple",
            status: "draft",
            description: "",
            short_description: "",
            sku: "",
            regular_price: "",
            sale_price: "",
            catalog_visibility: "visible",
            featured: false,
            manage_stock: true,
            stock_quantity: 0,
            stock_status: "instock",
            backorders: "no",
            weight: "",
            length: "",
            width: "",
            height: "",
            shipping_class_id: 0,
            brand_id: 0,
            tags: [],
            category_ids: [],
            image: null,
            gallery: [],
            attributes: [],
            default_attributes: {},
            variations: []
        };
    }

    async function renderProductForm(id) {
        setTitle(id ? "Edit Product" : "Add Product");
        app.innerHTML = loading(id ? "Loading product…" : "Preparing product form…");
        try {
            var results = await Promise.all([
                api("products/options"),
                id ? api("products/" + Number(id)) : Promise.resolve(blankProduct())
            ]);
            var options = results[0];
            var product = Object.assign(blankProduct(), results[1] || {});
            var state = {
                options: options,
                product: product,
                featured: product.image || null,
                gallery: Array.isArray(product.gallery) ? product.gallery.slice() : [],
                tags: Array.isArray(product.tags) ? product.tags.map(function (tag) { return typeof tag === "string" ? tag : (tag && typeof tag.name === "string" ? tag.name : ""); }).filter(Boolean) : [],
                attributes: Array.isArray(product.attributes) ? product.attributes.map(normalizeAttribute) : [],
                variations: Array.isArray(product.variations) ? product.variations.map(function (v) { return Object.assign({}, v, { attributes: Object.assign({}, v.attributes || {}) }); }) : []
            };

            app.innerHTML = productFormHtml(state);
            attachProductForm(state);
        } catch (error) {
            app.innerHTML = errorState(error, "scfwc-retry-product-form");
            var retry = document.getElementById("scfwc-retry-product-form");
            if (retry) retry.addEventListener("click", function () { renderProductForm(id); });
        }
    }

    function normalizeAttribute(attribute) {
        var copy = Object.assign({ id: 0, name: "", taxonomy: "", is_taxonomy: false, options: [], visible: true, variation: true, position: 0 }, attribute || {});
        copy.options = (copy.options || []).map(function (option) {
            return typeof option === "object" ? Object.assign({ id: 0, value: "", label: "" }, option) : { id: 0, value: String(option), label: String(option) };
        });
        return copy;
    }

    function productFormHtml(state) {
        var p = state.product;
        var categories = (state.options.categories || []).map(function (category) {
            var checked = (p.category_ids || []).map(Number).indexOf(Number(category.id)) !== -1 ? "checked" : "";
            var indent = category.parent ? "— " : "";
            return '<label class="scfwc-category-option"><input type="checkbox" name="category_ids" value="' + category.id + '" ' + checked + '><span>' + esc(indent + category.name) + "</span></label>";
        }).join("");
        var statusOptions = Object.keys(state.options.statuses || {}).map(function (key) { return '<option value="' + attr(key) + '" ' + (p.status === key ? "selected" : "") + '>' + esc(state.options.statuses[key]) + "</option>"; }).join("");
        var visibilityOptions = Object.keys(state.options.catalog_visibility || {}).map(function (key) { return '<option value="' + attr(key) + '" ' + (p.catalog_visibility === key ? "selected" : "") + '>' + esc(state.options.catalog_visibility[key]) + "</option>"; }).join("");
        var stockOptions = Object.keys(state.options.stock_statuses || {}).map(function (key) { return '<option value="' + attr(key) + '" ' + (p.stock_status === key ? "selected" : "") + '>' + esc(state.options.stock_statuses[key]) + "</option>"; }).join("");
        var backorderOptions = Object.keys(state.options.backorders || {}).map(function (key) { return '<option value="' + attr(key) + '" ' + (p.backorders === key ? "selected" : "") + '>' + esc(state.options.backorders[key]) + "</option>"; }).join("");
        var brandOptions = (state.options.brands || []).map(function (b) {
            return '<option value="' + attr(b.id) + '" ' + (Number(p.brand_id) === Number(b.id) ? "selected" : "") + '>' + esc(b.name) + '</option>';
        }).join("");
        var shippingClassOptions = (state.options.shipping_classes || []).map(function (sc) {
            return '<option value="' + attr(sc.id) + '" ' + (Number(p.shipping_class_id) === Number(sc.id) ? "selected" : "") + '>' + esc(sc.name) + '</option>';
        }).join("");
        var weightUnit = esc(C.weightUnit || "kg");
        var dimUnit = esc(C.dimensionUnit || "cm");

        return '<section class="scfwc-page-head"><div><a class="scfwc-back-link" href="' + attr(routeUrl("products")) + '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5"></path><path d="m11 18-6-6 6-6"></path></svg>Back to Products</a><span>' + (p.id ? "EDIT PRODUCT" : "NEW PRODUCT") + '</span><h2>' + esc(p.id ? p.name : "Create Product") + '</h2><p>Manage product information, pricing, shipping, tags, inventory and variations.</p></div>' + (p.permalink ? '<div class="scfwc-head-actions"><a class="scfwc-btn scfwc-btn-secondary" href="' + attr(p.permalink) + '" target="_blank" rel="noopener">View Product</a></div>' : "") + '</section>' +
            '<form id="scfwc-product-form" class="scfwc-product-form"><div class="scfwc-product-layout"><div class="scfwc-product-main">' +
            '<section class="scfwc-panel"><div class="scfwc-panel-head"><div><span>BASIC INFORMATION</span><h3>Product Details</h3></div></div><div class="scfwc-form"><label><span>Product Name *</span><input name="name" type="text" value="' + attr(p.name) + '" required></label><div class="scfwc-form-grid scfwc-form-grid-2"><label><span>Product Type</span><select name="type" ' + (p.id ? "disabled" : "") + '><option value="simple" ' + (p.type === "simple" ? "selected" : "") + '>Simple Product</option><option value="variable" ' + (p.type === "variable" ? "selected" : "") + '>Variable Product</option></select></label><label><span>SKU</span><input name="sku" type="text" value="' + attr(p.sku) + '" placeholder="Unique SKU"></label></div><label><span>Short Description</span><textarea name="short_description" rows="3" placeholder="Brief product summary">' + esc(p.short_description) + '</textarea></label>' +
            '<div class="scfwc-editor-wrapper"><div class="scfwc-editor-header"><span class="scfwc-editor-label">Full Description</span><div class="scfwc-editor-mode-toggle" role="tablist"><button type="button" class="scfwc-editor-tab is-active" id="scfwc-mode-visual" role="tab" aria-selected="true">Visual</button><button type="button" class="scfwc-editor-tab" id="scfwc-mode-code" role="tab" aria-selected="false">Code</button></div></div><div class="scfwc-editor-toolbar" id="scfwc-desc-toolbar"><div class="scfwc-editor-btn-group"><button type="button" class="scfwc-editor-btn" data-cmd="bold" title="Bold"><strong>B</strong></button><button type="button" class="scfwc-editor-btn" data-cmd="italic" title="Italic"><em>I</em></button><button type="button" class="scfwc-editor-btn" data-format="h2" title="Heading 2">H2</button><button type="button" class="scfwc-editor-btn" data-format="h3" title="Heading 3">H3</button><button type="button" class="scfwc-editor-btn" data-format="p" title="Paragraph">¶</button></div><div class="scfwc-editor-btn-group"><button type="button" class="scfwc-editor-btn" data-cmd="insertUnorderedList" title="Bullet List"><svg viewBox="0 0 24 24"><line x1="8" y1="6" x2="21" y2="6"></line><line x1="8" y1="12" x2="21" y2="12"></line><line x1="8" y1="18" x2="21" y2="18"></line><line x1="3" y1="6" x2="3.01" y2="6"></line><line x1="3" y1="12" x2="3.01" y2="12"></line><line x1="3" y1="18" x2="3.01" y2="18"></line></svg></button><button type="button" class="scfwc-editor-btn" data-cmd="insertOrderedList" title="Numbered List"><svg viewBox="0 0 24 24"><line x1="10" y1="6" x2="21" y2="6"></line><line x1="10" y1="12" x2="21" y2="12"></line><line x1="10" y1="18" x2="21" y2="18"></line><path d="M4 6h1v4"></path><path d="M4 10h2"></path><path d="M6 18H4c0-1 2-2 2-3s-1-1.5-2-1"></path></svg></button><button type="button" class="scfwc-editor-btn" data-format="blockquote" title="Quote"><svg viewBox="0 0 24 24"><path d="M3 21c3 0 7-1 7-8V5c0-1.25-.756-2.017-2-2H4c-1.25 0-2 .75-2 1.972V11c0 1.25.75 2 2 2 1 0 1 0 1 1v1c0 1-1 2-2 2s-1 .008-1 1.031V20c0 1 0 1 1 1z"></path><path d="M15 21c3 0 7-1 7-8V5c0-1.25-.757-2.017-2-2h-4c-1.25 0-2 .75-2 1.972V11c0 1.25.75 2 2 2 1 0 1 0 1 1v1c0 1-1 2-2 2s-1 .008-1 1.031V20c0 1 0 1 1 1z"></path></svg></button></div><div class="scfwc-editor-btn-group"><button type="button" class="scfwc-editor-btn" data-action="link" title="Insert Link"><svg viewBox="0 0 24 24"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path></svg></button><button type="button" class="scfwc-editor-btn" data-action="unlink" title="Remove Link"><svg viewBox="0 0 24 24"><path d="m18.84 12.25 1.72-1.71a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="m5.16 11.75-1.72 1.71a5 5 0 0 0 7.07 7.07l1.71-1.71"></path><line x1="2" y1="2" x2="22" y2="22"></line></svg></button><button type="button" class="scfwc-editor-btn scfwc-editor-btn-media" data-action="media" title="Insert Media"><svg viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg><span>Add Media</span></button></div></div><div class="scfwc-editor-body"><div class="scfwc-editor-visual" id="scfwc-desc-visual" contenteditable="true"></div><textarea name="description" id="scfwc-desc-code" class="scfwc-editor-code" rows="12" placeholder="Write HTML product description..." hidden>' + esc(p.description) + '</textarea></div></div></div></section>' +
            '<section class="scfwc-panel" id="scfwc-simple-pricing"><div class="scfwc-panel-head"><div><span>PRICING</span><h3>Price</h3></div></div><div class="scfwc-simple-price-fields scfwc-form-grid scfwc-form-grid-2"><label><span>Regular Price (' + esc(state.options.currency_symbol || C.currencySymbol) + ')</span><input name="regular_price" type="number" min="0" step="0.01" value="' + attr(p.regular_price) + '"></label><label><span>Sale Price (' + esc(state.options.currency_symbol || C.currencySymbol) + ')</span><input name="sale_price" type="number" min="0" step="0.01" value="' + attr(p.sale_price) + '"></label></div><div class="scfwc-variable-pricing-notice scfwc-info-card is-muted" id="scfwc-variable-pricing-notice" style="display:none;"><div class="scfwc-info-icon"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg></div><div><strong>Variable Product Pricing</strong><p>Pricing for variable products is managed per variation in the Attributes &amp; Variations section below.</p></div></div></section>' +
            '<section class="scfwc-panel"><div class="scfwc-panel-head"><div><span>INVENTORY & SHIPPING</span><h3>Stock & Shipping</h3></div></div><div class="scfwc-form"><label class="scfwc-checkbox-field"><input name="manage_stock" type="checkbox" value="1" ' + (p.manage_stock ? "checked" : "") + '><span>Manage stock quantity</span></label><div class="scfwc-form-grid scfwc-form-grid-3 scfwc-stock-fields"><label><span>Quantity</span><input name="stock_quantity" type="number" step="1" value="' + attr(p.stock_quantity == null ? "" : p.stock_quantity) + '"></label><label><span>Stock Status</span><select name="stock_status">' + stockOptions + '</select></label><label><span>Backorders</span><select name="backorders">' + backorderOptions + '</select></label></div><div class="scfwc-form-grid scfwc-form-grid-2"><label><span>Shipping Class</span><select name="shipping_class_id"><option value="0" ' + (!p.shipping_class_id ? "selected" : "") + '>No shipping class</option>' + shippingClassOptions + '</select></label></div><div class="scfwc-form-grid scfwc-form-grid-4"><label><span>Weight (' + weightUnit + ')</span><input name="weight" type="number" min="0" step="0.01" value="' + attr(p.weight) + '"></label><label><span>Length (' + dimUnit + ')</span><input name="length" type="number" min="0" step="0.01" value="' + attr(p.length) + '"></label><label><span>Width (' + dimUnit + ')</span><input name="width" type="number" min="0" step="0.01" value="' + attr(p.width) + '"></label><label><span>Height (' + dimUnit + ')</span><input name="height" type="number" min="0" step="0.01" value="' + attr(p.height) + '"></label></div></div></section>' +
            '<section class="scfwc-panel scfwc-variable-section" id="scfwc-variable-section"><div class="scfwc-panel-head"><div><span>VARIABLE PRODUCT</span><h3>Attributes & Variations</h3></div><button type="button" class="scfwc-btn scfwc-btn-secondary scfwc-btn-small" id="scfwc-add-attribute">Add Attribute</button></div><div id="scfwc-attributes"></div><div class="scfwc-variation-toolbar"><button type="button" class="scfwc-btn scfwc-btn-primary" id="scfwc-generate-variations">Generate / Sync Variations</button><p>Use attributes such as Size or Color, then generate combinations.</p></div><div id="scfwc-variations"></div></section>' +
            '</div><aside class="scfwc-product-side">' +
            '<section class="scfwc-panel scfwc-sticky-panel"><div class="scfwc-panel-head"><div><span>PUBLISHING</span><h3>Save Product</h3></div></div><div class="scfwc-form"><label><span>Status</span><select name="status">' + statusOptions + '</select></label><label><span>Catalog Visibility</span><select name="catalog_visibility">' + visibilityOptions + '</select></label><label class="scfwc-checkbox-field"><input name="featured" type="checkbox" value="1" ' + (p.featured ? "checked" : "") + '><span>Featured product</span></label><button type="submit" class="scfwc-btn scfwc-btn-primary scfwc-btn-block" id="scfwc-save-product">' + (p.id ? "Update Product" : "Create Product") + '</button><a class="scfwc-btn scfwc-btn-secondary scfwc-btn-block" href="' + attr(routeUrl("products")) + '">Cancel</a></div></section>' +
            '<section class="scfwc-panel"><div class="scfwc-panel-head"><div><span>MEDIA</span><h3>Product Images</h3></div></div><div id="scfwc-featured-media"></div><input id="scfwc-featured-file" type="file" accept="image/*" hidden><button type="button" class="scfwc-btn scfwc-btn-secondary scfwc-btn-block" id="scfwc-upload-featured">Upload Featured Image</button><div class="scfwc-gallery-head"><strong>Gallery</strong><button type="button" id="scfwc-upload-gallery">Add Images</button></div><div id="scfwc-gallery-media" class="scfwc-media-grid"></div><input id="scfwc-gallery-file" type="file" accept="image/*" multiple hidden></section>' +
            '<section class="scfwc-panel"><div class="scfwc-panel-head"><div><span>ORGANIZATION</span><h3>Categories</h3></div></div><div class="scfwc-category-list" id="scfwc-category-list">' + categories + '</div>' + (C.permissions.manage_product_categories ? '<div class="scfwc-inline-add"><input id="scfwc-new-category" type="text" placeholder="New category"><button type="button" id="scfwc-create-category">Add</button></div>' : '') + '</section>' +
            (state.options.has_brand_taxonomy ? '<section class="scfwc-panel"><div class="scfwc-panel-head"><div><span>ORGANIZATION</span><h3>Brand</h3></div></div><div class="scfwc-form"><label><span>Product Brand</span><input type="text" id="scfwc-brand-filter" placeholder="Search or filter brands..." class="scfwc-brand-filter-input" style="' + (state.options.brands && state.options.brands.length > 5 ? '' : 'display:none;') + '"><select name="brand_id" id="scfwc-brand-select"><option value="0">No brand assigned</option>' + brandOptions + '</select></label><p class="scfwc-field-hint">Assign an authentic brand to organize and promote your catalog.</p>' + (C.permissions.manage_product_brands ? '<div class="scfwc-inline-add" style="margin-top: 10px;"><input id="scfwc-new-brand-name" type="text" placeholder="New brand name..."><button type="button" id="scfwc-create-brand">Add Brand</button></div>' : '') + '</div></section>' : '') +
            '<section class="scfwc-panel"><div class="scfwc-panel-head"><div><span>ORGANIZATION</span><h3>Product Tags</h3></div><span class="scfwc-tag-counter" id="scfwc-tag-count">0 tags</span></div><div class="scfwc-tags-widget" id="scfwc-tags-widget"><div class="scfwc-tag-chips" id="scfwc-tag-chips"></div><div class="scfwc-tag-input-row" id="scfwc-tag-input-row"><input type="text" id="scfwc-new-tag" placeholder="Add a tag..." list="scfwc-available-tags-list"><datalist id="scfwc-available-tags-list">' + (state.options.available_tags || []).map(function (t) { return '<option value="' + attr(typeof t === 'string' ? t : t.name) + '">'; }).join("") + '</datalist><button type="button" class="scfwc-btn scfwc-btn-secondary scfwc-btn-small" id="scfwc-add-tag-btn">Add</button></div><p class="scfwc-field-hint" id="scfwc-tag-limit-msg">Add descriptive tags to help customers find this product.</p></div></section>' +
            '</aside></div></form>';
    }

    function attachProductForm(state) {
        var form = document.getElementById("scfwc-product-form");
        var typeSelect = form.elements.type;
        var variableSection = document.getElementById("scfwc-variable-section");
        var simplePricing = document.getElementById("scfwc-simple-pricing");
        var attributesContainer = document.getElementById("scfwc-attributes");
        var variationsContainer = document.getElementById("scfwc-variations");
        state.initialShortDescription = state.product.short_description || "";

        state.editorMode = "visual";
        var visualEl = document.getElementById("scfwc-desc-visual");
        var codeEl = document.getElementById("scfwc-desc-code");
        var modeVisualBtn = document.getElementById("scfwc-mode-visual");
        var modeCodeBtn = document.getElementById("scfwc-mode-code");
        var toolbar = document.getElementById("scfwc-desc-toolbar");

        if (visualEl && codeEl) {
            visualEl.innerHTML = state.product.description || "";

            function setEditorMode(mode) {
                state.editorMode = mode;
                if (mode === "visual") {
                    visualEl.innerHTML = codeEl.value;
                    visualEl.style.display = "block";
                    codeEl.hidden = true;
                    toolbar.style.display = "flex";
                    modeVisualBtn.classList.add("is-active");
                    modeVisualBtn.setAttribute("aria-selected", "true");
                    modeCodeBtn.classList.remove("is-active");
                    modeCodeBtn.setAttribute("aria-selected", "false");
                } else {
                    codeEl.value = visualEl.innerHTML;
                    codeEl.hidden = false;
                    visualEl.style.display = "none";
                    toolbar.style.display = "none";
                    modeCodeBtn.classList.add("is-active");
                    modeCodeBtn.setAttribute("aria-selected", "true");
                    modeVisualBtn.classList.remove("is-active");
                    modeVisualBtn.setAttribute("aria-selected", "false");
                }
            }

            modeVisualBtn.addEventListener("click", function () { setEditorMode("visual"); });
            modeCodeBtn.addEventListener("click", function () { setEditorMode("code"); });

            if (toolbar) {
                toolbar.querySelectorAll("[data-cmd]").forEach(function (btn) {
                    btn.addEventListener("click", function () {
                        visualEl.focus();
                        document.execCommand(btn.dataset.cmd, false, null);
                    });
                });
                toolbar.querySelectorAll("[data-format]").forEach(function (btn) {
                    btn.addEventListener("click", function () {
                        visualEl.focus();
                        document.execCommand("formatBlock", false, "<" + btn.dataset.format + ">");
                    });
                });
                var linkBtn = toolbar.querySelector('[data-action="link"]');
                if (linkBtn) {
                    linkBtn.addEventListener("click", function () {
                        visualEl.focus();
                        var url = window.prompt("Enter link URL (e.g. https://example.com):", "https://");
                        if (url && url !== "https://") {
                            document.execCommand("createLink", false, url);
                        }
                    });
                }
                var unlinkBtn = toolbar.querySelector('[data-action="unlink"]');
                if (unlinkBtn) {
                    unlinkBtn.addEventListener("click", function () {
                        visualEl.focus();
                        document.execCommand("unlink", false, null);
                    });
                }
                var mediaBtn = toolbar.querySelector('[data-action="media"]');
                if (mediaBtn) {
                    mediaBtn.addEventListener("click", async function () {
                        var file = await chooseFile(false);
                        if (!file) return;
                        try {
                            var uploaded = await uploadImage(file, state.product.id || 0, state.product.name);
                            visualEl.focus();
                            var imgHtml = '<img src="' + attr(uploaded.url || uploaded.thumbnail) + '" alt="' + attr(uploaded.alt || state.product.name) + '">';
                            document.execCommand("insertHTML", false, imgHtml);
                            toast("success", "Image inserted into product description.", "Media inserted");
                        } catch (err) {
                            toast("error", err.message, "Image insert failed");
                        }
                    });
                }
            }
        }

        function renderTags() {
            var chipsContainer = document.getElementById("scfwc-tag-chips");
            var counter = document.getElementById("scfwc-tag-count");
            var input = document.getElementById("scfwc-new-tag");
            var addBtn = document.getElementById("scfwc-add-tag-btn");
            var hint = document.getElementById("scfwc-tag-limit-msg");
            if (!chipsContainer || !counter) return;
            var count = state.tags.length;
            var limit = Math.max(0, Number(C.tagLimit) || 0);
            var isFull = limit > 0 && count >= limit;
            counter.textContent = limit ? count + " / " + limit : count + (count === 1 ? " tag" : " tags");
            counter.classList.toggle("is-limit", isFull);
            chipsContainer.innerHTML = count ? state.tags.map(function (tag, idx) {
                return '<span class="scfwc-tag-chip">' + esc(tag) + '<button type="button" class="scfwc-tag-chip-remove" data-remove-tag="' + idx + '" aria-label="Remove tag">&times;</button></span>';
            }).join("") : '<span class="scfwc-field-hint">No tags assigned yet.</span>';
            chipsContainer.querySelectorAll("[data-remove-tag]").forEach(function (btn) {
                btn.addEventListener("click", function () {
                    state.tags.splice(Number(btn.dataset.removeTag), 1);
                    renderTags();
                });
            });
            input.disabled = isFull;
            addBtn.disabled = isFull;
            input.placeholder = isFull ? "Tag limit reached" : "Add a tag...";
            hint.textContent = limit ? "This store allows up to " + limit + " product tags." : "Add descriptive tags to help customers find this product.";
        }

        function addTagFromInput() {
            var input = document.getElementById("scfwc-new-tag");
            if (!input) return;
            var tagName = input.value.trim();
            if (!tagName) return;
            var limit = Math.max(0, Number(C.tagLimit) || 0);
            if (limit && state.tags.length >= limit) {
                toast("error", "This store allows a maximum of " + limit + " tags per product.", "Tag limit reached");
                return;
            }
            if (state.tags.some(function (t) { return t.toLowerCase() === tagName.toLowerCase(); })) {
                toast("info", "This tag has already been added.", "Duplicate tag");
                return;
            }
            state.tags.push(tagName);
            input.value = "";
            renderTags();
        }

        function syncType() {
            var type = typeSelect ? typeSelect.value : state.product.type;
            var isVariable = (type === "variable");
            variableSection.hidden = !isVariable;

            if (simplePricing) {
                simplePricing.hidden = false;
                var simpleFields = simplePricing.querySelector(".scfwc-simple-price-fields");
                var varNotice = document.getElementById("scfwc-variable-pricing-notice");
                if (simpleFields) simpleFields.style.display = isVariable ? "none" : "";
                if (varNotice) varNotice.style.display = isVariable ? "flex" : "none";
            }

        }

        function renderMedia() {
            var featured = document.getElementById("scfwc-featured-media");
            featured.innerHTML = state.featured ? '<div class="scfwc-featured-preview"><img src="' + attr(state.featured.url || state.featured.thumbnail) + '" alt=""><button type="button" id="scfwc-remove-featured" aria-label="Remove featured image"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12"></path><path d="M18 6 6 18"></path></svg></button></div>' : '<div class="scfwc-media-empty"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"></rect><circle cx="9" cy="10" r="2"></circle><path d="m3 17 5-5 4 4 3-3 6 6"></path></svg><span>No featured image</span></div>';
            var gallery = document.getElementById("scfwc-gallery-media");
            gallery.innerHTML = state.gallery.map(function (image, index) { return '<div class="scfwc-gallery-item"><img src="' + attr(image.thumbnail || image.url) + '" alt=""><button type="button" data-remove-gallery="' + index + '" aria-label="Remove image"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12"></path><path d="M18 6 6 18"></path></svg></button></div>'; }).join("");
            var removeFeatured = document.getElementById("scfwc-remove-featured");
            if (removeFeatured) removeFeatured.addEventListener("click", function () { state.featured = null; renderMedia(); });
            gallery.querySelectorAll("[data-remove-gallery]").forEach(function (button) { button.addEventListener("click", function () { state.gallery.splice(Number(button.dataset.removeGallery), 1); renderMedia(); }); });
        }

        function renderAttributes() {
            attributesContainer.innerHTML = state.attributes.length ? state.attributes.map(function (attribute, index) {
                var labels = (attribute.options || []).map(function (option) { return option.label; }).join(", ");
                return '<article class="scfwc-attribute-row" data-index="' + index + '"><div class="scfwc-attribute-head"><strong>Attribute ' + (index + 1) + (attribute.is_taxonomy ? " · Global" : "") + '</strong><button type="button" data-remove-attribute="' + index + '" aria-label="Remove attribute"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16"></path><path d="m9 7 1-3h4l1 3"></path><path d="m6 7 1 14h10l1-14"></path></svg></button></div><div class="scfwc-form-grid scfwc-form-grid-2"><label><span>Name</span><input data-attribute-name type="text" value="' + attr(attribute.name) + '" ' + (attribute.is_taxonomy ? "readonly" : "") + '></label><label><span>Values (comma separated)</span><input data-attribute-values type="text" value="' + attr(labels) + '" ' + (attribute.is_taxonomy ? "readonly" : "") + '></label></div><div class="scfwc-inline-checks"><label class="scfwc-checkbox-field"><input data-attribute-visible type="checkbox" ' + (attribute.visible ? "checked" : "") + '><span>Visible on product page</span></label><label class="scfwc-checkbox-field"><input data-attribute-variation type="checkbox" ' + (attribute.variation ? "checked" : "") + '><span>Used for variations</span></label></div></article>';
            }).join("") : '<div class="scfwc-compact-empty"><strong>No attributes yet</strong><p>Add Size, Color or another option to build variations.</p></div>';
            attributesContainer.querySelectorAll("[data-remove-attribute]").forEach(function (button) {
                button.addEventListener("click", async function () {
                    var index = Number(button.dataset.removeAttribute);
                    var ok = await confirmAction({ title: "Remove attribute?", message: "Removing an attribute can also remove variations that depend on it.", confirmLabel: "Remove", danger: true });
                    if (!ok) return;
                    syncAttributesFromDom();
                    state.attributes.splice(index, 1);
                    renderAttributes();
                });
            });
        }

        function syncAttributesFromDom() {
            var next = [];
            attributesContainer.querySelectorAll(".scfwc-attribute-row").forEach(function (row) {
                var index = Number(row.dataset.index);
                var original = state.attributes[index] || normalizeAttribute({});
                var name = row.querySelector("[data-attribute-name]").value.trim();
                var values = row.querySelector("[data-attribute-values]").value.split(",").map(function (v) { return v.trim(); }).filter(Boolean);
                var attribute = Object.assign({}, original, {
                    name: name,
                    visible: row.querySelector("[data-attribute-visible]").checked,
                    variation: row.querySelector("[data-attribute-variation]").checked,
                    position: next.length
                });
                if (!attribute.is_taxonomy) attribute.options = values.map(function (value) { return { id: 0, value: value, label: value }; });
                next.push(attribute);
            });
            state.attributes = next;
        }

        function variationDefinitions() {
            return state.attributes.filter(function (attribute) { return attribute.variation && attribute.name && attribute.options && attribute.options.length; }).map(function (attribute) {
                return {
                    key: attribute.is_taxonomy ? attribute.taxonomy : slug(attribute.name),
                    name: attribute.name,
                    options: attribute.options
                };
            });
        }

        function comboSignature(attributes) {
            return Object.keys(attributes || {}).sort().map(function (key) { return key + "=" + attributes[key]; }).join("|");
        }

        function combinations(definitions, index, current, output) {
            index = index || 0;
            current = current || {};
            output = output || [];
            if (index >= definitions.length) {
                output.push(Object.assign({}, current));
                return output;
            }
            var definition = definitions[index];
            definition.options.forEach(function (option) {
                current[definition.key] = option.value;
                combinations(definitions, index + 1, current, output);
            });
            delete current[definition.key];
            return output;
        }

        function variationLabel(attributes) {
            var definitions = variationDefinitions();
            return definitions.map(function (definition) {
                var raw = attributes[definition.key] || "Any";
                var match = definition.options.find(function (option) { return String(option.value) === String(raw); });
                return definition.name + ": " + (match ? match.label : raw);
            }).join(" · ");
        }

        function syncVariationsFromDom() {
            var next = [];
            variationsContainer.querySelectorAll(".scfwc-variation-card").forEach(function (card) {
                var index = Number(card.dataset.index);
                var original = state.variations[index] || {};
                next.push(Object.assign({}, original, {
                    id: Number(card.dataset.variationId || 0),
                    regular_price: card.querySelector('[data-field="regular_price"]').value,
                    sale_price: card.querySelector('[data-field="sale_price"]').value,
                    sku: card.querySelector('[data-field="sku"]').value,
                    manage_stock: card.querySelector('[data-field="manage_stock"]').checked,
                    stock_quantity: card.querySelector('[data-field="stock_quantity"]').value,
                    stock_status: card.querySelector('[data-field="stock_status"]').value,
                    weight: card.querySelector('[data-field="weight"]') ? card.querySelector('[data-field="weight"]').value : "",
                    length: card.querySelector('[data-field="length"]') ? card.querySelector('[data-field="length"]').value : "",
                    width: card.querySelector('[data-field="width"]') ? card.querySelector('[data-field="width"]').value : "",
                    height: card.querySelector('[data-field="height"]') ? card.querySelector('[data-field="height"]').value : "",
                    shipping_class_id: card.querySelector('[data-field="shipping_class_id"]') ? card.querySelector('[data-field="shipping_class_id"]').value : "",
                    enabled: card.querySelector('[data-field="enabled"]').checked,
                    image_id: original.image && original.image.id ? original.image.id : (original.image_id || 0),
                    image: original.image || null,
                }));
            });
            state.variations = next;
        }

        function renderVariations() {
            var weightUnit = esc(C.weightUnit || "kg");
            var dimUnit = esc(C.dimensionUnit || "cm");
            variationsContainer.innerHTML = state.variations.length ? state.variations.map(function (variation, index) {
                var stockOptions = Object.keys(state.options.stock_statuses || {}).map(function (key) { return '<option value="' + attr(key) + '" ' + (variation.stock_status === key ? "selected" : "") + '>' + esc(state.options.stock_statuses[key]) + "</option>"; }).join("");
                var image = variation.image ? '<img src="' + attr(variation.image.thumbnail || variation.image.url) + '" alt="">' : '<span>' + esc(String(index + 1)) + "</span>";
                var scOptions = (state.options.shipping_classes || []).map(function (sc) {
                    return '<option value="' + attr(sc.id) + '" ' + (String(variation.shipping_class_id) === String(sc.id) ? "selected" : "") + '>' + esc(sc.name) + '</option>';
                }).join("");
                return '<article class="scfwc-variation-card" data-index="' + index + '" data-variation-id="' + Number(variation.id || 0) + '"><div class="scfwc-variation-head"><div class="scfwc-variation-image">' + image + '</div><div><strong>' + esc(variationLabel(variation.attributes || {})) + '</strong><small>' + (variation.id ? "Variation #" + variation.id : "New variation") + '</small></div><div class="scfwc-variation-head-actions"><label class="scfwc-switch"><input data-field="enabled" type="checkbox" ' + (variation.enabled !== false ? "checked" : "") + '><span></span></label><button type="button" data-remove-variation="' + index + '" aria-label="Remove variation"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16"></path><path d="m9 7 1-3h4l1 3"></path><path d="m6 7 1 14h10l1-14"></path></svg></button></div></div><div class="scfwc-form-grid scfwc-form-grid-3"><label><span>Regular Price</span><input data-field="regular_price" type="number" min="0" step="0.01" value="' + attr(variation.regular_price || "") + '"></label><label><span>Sale Price</span><input data-field="sale_price" type="number" min="0" step="0.01" value="' + attr(variation.sale_price || "") + '"></label><label><span>SKU</span><input data-field="sku" type="text" value="' + attr(variation.sku || "") + '"></label></div><div class="scfwc-form-grid scfwc-form-grid-3"><label class="scfwc-checkbox-field"><input data-field="manage_stock" type="checkbox" ' + (variation.manage_stock ? "checked" : "") + '><span>Manage stock</span></label><label><span>Quantity</span><input data-field="stock_quantity" type="number" step="1" value="' + attr(variation.stock_quantity == null ? "" : variation.stock_quantity) + '"></label><label><span>Stock Status</span><select data-field="stock_status">' + stockOptions + '</select></label></div><div class="scfwc-form-grid scfwc-form-grid-2"><label><span>Shipping Class</span><select data-field="shipping_class_id"><option value="" ' + (!variation.shipping_class_id ? "selected" : "") + '>Same as parent</option>' + scOptions + '</select></label><label><span>Weight (' + weightUnit + ')</span><input data-field="weight" type="number" min="0" step="0.01" value="' + attr(variation.weight || "") + '"></label></div><div class="scfwc-form-grid scfwc-form-grid-3"><label><span>Length (' + dimUnit + ')</span><input data-field="length" type="number" min="0" step="0.01" value="' + attr(variation.length || "") + '"></label><label><span>Width (' + dimUnit + ')</span><input data-field="width" type="number" min="0" step="0.01" value="' + attr(variation.width || "") + '"></label><label><span>Height (' + dimUnit + ')</span><input data-field="height" type="number" min="0" step="0.01" value="' + attr(variation.height || "") + '"></label></div>' + '<div class="scfwc-variation-media"><button type="button" class="scfwc-btn scfwc-btn-secondary scfwc-btn-small" data-upload-variation="' + index + '">Upload Variation Image</button></div></article>';
            }).join("") : '<div class="scfwc-compact-empty"><strong>No variations generated</strong><p>Add variation attributes, then generate combinations.</p></div>';
            variationsContainer.querySelectorAll("[data-remove-variation]").forEach(function (button) {
                button.addEventListener("click", async function () {
                    var index = Number(button.dataset.removeVariation);
                    var variation = state.variations[index];
                    var varLabel = variation ? variationLabel(variation.attributes || {}) : "this variation";
                    var ok = await confirmAction({
                        title: "Remove variation?",
                        message: "Are you sure you want to remove " + varLabel + "? This change will take effect when the product is saved.",
                        confirmLabel: "Remove Variation",
                        danger: true
                    });
                    if (!ok) return;
                    syncVariationsFromDom();
                    state.variations.splice(index, 1);
                    renderVariations();
                });
            });
            variationsContainer.querySelectorAll("[data-upload-variation]").forEach(function (button) { button.addEventListener("click", function () { uploadVariationImage(Number(button.dataset.uploadVariation)); }); });
        }

        async function uploadVariationImage(index) {
            var file = await chooseFile(false);
            if (!file) return;
            try {
                var image = await uploadImage(file, state.product.id || 0, state.product.name);
                syncVariationsFromDom();
                state.variations[index].image = image;
                state.variations[index].image_id = image.id;
                renderVariations();
                toast("success", "Variation image uploaded.", "Image uploaded");
            } catch (error) {
                toast("error", error.message, "Upload failed");
            }
        }

        async function generateVariations() {
            syncAttributesFromDom();
            syncVariationsFromDom();
            var definitions = variationDefinitions();
            if (!definitions.length) {
                toast("error", "Add at least one attribute marked for variations.", "Cannot generate variations");
                return;
            }
            var combos = combinations(definitions);
            if (combos.length > 30) {
                var ok = await confirmAction({
                    title: "Large combination count",
                    message: "This will create " + combos.length + " variation combinations. Generating many variations can affect store performance. Do you want to continue?",
                    confirmLabel: "Generate " + combos.length + " Variations",
                    danger: false
                });
                if (!ok) return;
            } else if (state.variations.length > 0) {
                var ok = await confirmAction({
                    title: "Sync variations?",
                    message: "Generating variations will keep existing variations where attributes match and add missing combinations. Continue?",
                    confirmLabel: "Sync Variations",
                    danger: false
                });
                if (!ok) return;
            }
            var existing = {};
            state.variations.forEach(function (variation) { existing[comboSignature(variation.attributes)] = variation; });
            state.variations = combos.map(function (attributes) {
                var found = existing[comboSignature(attributes)];
                return found || {
                    id: 0,
                    attributes: attributes,
                    regular_price: "",
                    sale_price: "",
                    sku: "",
                    manage_stock: true,
                    stock_quantity: 0,
                    stock_status: "instock",
                    weight: "",
                    length: "",
                    width: "",
                    height: "",
                    shipping_class_id: "",
                    enabled: true,
                    image: null,
                    image_id: 0
                };
            });
            renderVariations();
            toast("success", state.variations.length + " variation combinations are ready.", "Variations synced");
        }

        async function chooseFile(multiple) {
            return new Promise(function (resolve) {
                var input = document.createElement("input");
                input.type = "file";
                input.accept = "image/*";
                input.multiple = !!multiple;
                input.addEventListener("change", function () { resolve(multiple ? Array.from(input.files || []) : (input.files && input.files[0] ? input.files[0] : null)); }, { once: true });
                input.click();
            });
        }

        async function uploadImage(file, parentId, altText) {
            var body = new FormData();
            body.append("file", file);
            body.append("parent_id", parentId || 0);
            body.append("alt", altText || "");
            return api("media", { method: "POST", body: body });
        }

        document.getElementById("scfwc-upload-featured").addEventListener("click", function () { document.getElementById("scfwc-featured-file").click(); });
        document.getElementById("scfwc-featured-file").addEventListener("change", async function (event) {
            var file = event.target.files && event.target.files[0];
            if (!file) return;
            try {
                state.featured = await uploadImage(file, state.product.id || 0, form.elements.name.value);
                renderMedia();
                toast("success", "Featured image uploaded.", "Image uploaded");
            } catch (error) { toast("error", error.message, "Upload failed"); }
            event.target.value = "";
        });
        document.getElementById("scfwc-upload-gallery").addEventListener("click", function () { document.getElementById("scfwc-gallery-file").click(); });
        document.getElementById("scfwc-gallery-file").addEventListener("change", async function (event) {
            var files = Array.from(event.target.files || []);
            for (var i = 0; i < files.length; i++) {
                try { state.gallery.push(await uploadImage(files[i], state.product.id || 0, form.elements.name.value)); }
                catch (error) { toast("error", error.message, "One image failed"); }
            }
            renderMedia();
            event.target.value = "";
        });

        document.getElementById("scfwc-add-attribute").addEventListener("click", function () {
            syncAttributesFromDom();
            state.attributes.push(normalizeAttribute({ name: "", options: [], visible: true, variation: true, position: state.attributes.length }));
            renderAttributes();
        });
        document.getElementById("scfwc-generate-variations").addEventListener("click", generateVariations);

        var createCategoryBtn = document.getElementById("scfwc-create-category");
        if (createCategoryBtn) {
            createCategoryBtn.addEventListener("click", async function () {
            var input = document.getElementById("scfwc-new-category");
            var name = input.value.trim();
            if (!name) return;
            try {
                var category = await api("products/categories", { method: "POST", body: { name: name } });
                state.options.categories.push(category);
                var list = document.getElementById("scfwc-category-list");
                list.insertAdjacentHTML("beforeend", '<label class="scfwc-category-option"><input type="checkbox" name="category_ids" value="' + category.id + '" checked><span>' + esc(category.name) + "</span></label>");
                input.value = "";
                toast("success", "Category created and selected.", "Category added");
            } catch (error) { toast("error", error.message, "Category failed"); }
            });
        }

        var brandFilter = document.getElementById("scfwc-brand-filter");
        var brandSelect = document.getElementById("scfwc-brand-select") || form.elements.brand_id;
        if (brandFilter && brandSelect) {
            brandFilter.addEventListener("input", function () {
                var query = brandFilter.value.toLowerCase().trim();
                Array.from(brandSelect.options).forEach(function (opt) {
                    if (opt.value === "0") {
                        opt.hidden = false;
                        return;
                    }
                    opt.hidden = query && !opt.text.toLowerCase().includes(query);
                });
            });
        }

        var createBrandBtn = document.getElementById("scfwc-create-brand");
        if (createBrandBtn) {
            createBrandBtn.addEventListener("click", async function () {
                var input = document.getElementById("scfwc-new-brand-name");
                var name = input ? input.value.trim() : "";
                if (!name) {
                    toast("error", "Please enter a brand name.", "Brand name required");
                    return;
                }
                createBrandBtn.disabled = true;
                try {
                    var brand = await api("products/brands", { method: "POST", body: { name: name } });
                    if (!Array.isArray(state.options.brands)) {
                        state.options.brands = [];
                    }
                    var exists = state.options.brands.some(function (b) { return Number(b.id) === Number(brand.id); });
                    if (!exists) {
                        state.options.brands.push(brand);
                    }
                    var sel = document.getElementById("scfwc-brand-select") || form.elements.brand_id;
                    if (sel) {
                        var optFound = Array.from(sel.options).some(function (opt) { return Number(opt.value) === Number(brand.id); });
                        if (!optFound) {
                            var newOpt = document.createElement("option");
                            newOpt.value = brand.id;
                            newOpt.text = brand.name;
                            sel.appendChild(newOpt);
                        }
                        sel.value = String(brand.id);
                        if (brandFilter) {
                            brandFilter.value = "";
                            Array.from(sel.options).forEach(function (opt) { opt.hidden = false; });
                            if (state.options.brands.length > 5) {
                                brandFilter.style.display = "";
                            }
                        }
                    }
                    state.product.brand_id = brand.id;
                    state.product.brand_name = brand.name;
                    if (input) input.value = "";
                    if (brand.existing) {
                        toast("info", 'Selected existing brand "' + brand.name + '".', "Brand exists");
                    } else {
                        toast("success", 'Brand "' + brand.name + '" created and selected.', "Brand added");
                    }
                } catch (error) {
                    toast("error", error.message, "Brand creation failed");
                } finally {
                    createBrandBtn.disabled = false;
                }
            });
            var newBrandInput = document.getElementById("scfwc-new-brand-name");
            if (newBrandInput) {
                newBrandInput.addEventListener("keydown", function (e) {
                    if (e.key === "Enter") {
                        e.preventDefault();
                        createBrandBtn.click();
                    }
                });
            }
        }

        if (typeSelect) typeSelect.addEventListener("change", syncType);
        form.elements.manage_stock.addEventListener("change", function () { form.classList.toggle("is-managing-stock", form.elements.manage_stock.checked); });

        form.addEventListener("submit", async function (event) {
            event.preventDefault();
            syncAttributesFromDom();
            syncVariationsFromDom();

            if (state.editorMode === "visual" && visualEl) {
                form.elements.description.value = visualEl.innerHTML;
            } else if (codeEl) {
                form.elements.description.value = codeEl.value;
            }

            var productType = typeSelect ? typeSelect.value : state.product.type;
            var isVariable = (productType === "variable");

            var submittedShortDesc = form.elements.short_description.value;
            var shortDescChanged = (submittedShortDesc.trim() !== (state.initialShortDescription || "").trim());

            var payload = {
                name: form.elements.name.value,
                type: productType,
                status: form.elements.status.value,
                description: form.elements.description.value,
                short_description: submittedShortDesc,
                short_description_changed: shortDescChanged,
                sku: form.elements.sku.value,
                regular_price: isVariable ? "" : form.elements.regular_price.value,
                sale_price: isVariable ? "" : form.elements.sale_price.value,
                catalog_visibility: form.elements.catalog_visibility.value,
                featured: form.elements.featured.checked,
                manage_stock: form.elements.manage_stock.checked,
                stock_quantity: form.elements.stock_quantity.value,
                stock_status: form.elements.stock_status.value,
                backorders: form.elements.backorders.value,
                weight: form.elements.weight.value,
                length: form.elements.length.value,
                width: form.elements.width.value,
                height: form.elements.height.value,
                shipping_class_id: Number(form.elements.shipping_class_id ? form.elements.shipping_class_id.value : 0),
                brand_id: Number(form.elements.brand_id ? form.elements.brand_id.value : 0),
                tags: state.tags || [],
                category_ids: Array.from(form.querySelectorAll('input[name="category_ids"]:checked')).map(function (input) { return Number(input.value); }),
                image_id: state.featured ? Number(state.featured.id) : 0,
                gallery_image_ids: state.gallery.map(function (image) { return Number(image.id); }),
                attributes: state.attributes.map(function (attribute) {
                    return {
                        id: Number(attribute.id || 0),
                        name: attribute.name,
                        taxonomy: attribute.taxonomy || "",
                        option_ids: attribute.is_taxonomy ? attribute.options.map(function (o) { return Number(o.id); }).filter(Boolean) : [],
                        options: attribute.is_taxonomy ? [] : attribute.options.map(function (o) { return o.value; }),
                        visible: !!attribute.visible,
                        variation: !!attribute.variation,
                        position: attribute.position || 0
                    };
                }),
                default_attributes: state.product.default_attributes || {},
                variations: state.variations.map(function (variation) {
                    return {
                        id: Number(variation.id || 0),
                        attributes: variation.attributes || {},
                        regular_price: variation.regular_price || "",
                        sale_price: variation.sale_price || "",
                        sku: variation.sku || "",
                        manage_stock: !!variation.manage_stock,
                        stock_quantity: variation.stock_quantity,
                        stock_status: variation.stock_status || "instock",
                        weight: variation.weight || "",
                        length: variation.length || "",
                        width: variation.width || "",
                        height: variation.height || "",
                        shipping_class_id: variation.shipping_class_id !== "" && variation.shipping_class_id != null ? Number(variation.shipping_class_id) : 0,
                        enabled: variation.enabled !== false,
                        image_id: variation.image && variation.image.id ? Number(variation.image.id) : Number(variation.image_id || 0)
                    };
                })
            };
            if (productType !== "variable") {
                payload.attributes = [];
                payload.variations = [];
            }
            var save = document.getElementById("scfwc-save-product");
            save.disabled = true;
            save.textContent = state.product.id ? "Updating…" : "Creating…";
            try {
                var saved = await api(state.product.id ? "products/" + state.product.id : "products", { method: "POST", body: payload });
                toast("success", "The product was saved successfully.", "Product saved");
                window.location.href = routeUrl("products", saved.id);
            } catch (error) {
                toast("error", error.message, "Product save failed");
                save.disabled = false;
                save.textContent = state.product.id ? "Update Product" : "Create Product";
            }
        });

        renderMedia();
        renderAttributes();
        renderVariations();
        syncType();
        form.classList.toggle("is-managing-stock", form.elements.manage_stock.checked);
    }

    async function renderInventory() {
        setTitle("Inventory");
        app.innerHTML = '<section class="scfwc-page-head"><div><span>STOCK CONTROL</span><h2>Inventory</h2><p>Review stock levels for products and variations, then update quantities directly.</p></div></section><section class="scfwc-panel"><div class="scfwc-toolbar"><div class="scfwc-search-field"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-4-4"></path></svg><input id="scfwc-inventory-search" type="search" placeholder="Search product or SKU"></div><select id="scfwc-inventory-filter"><option value="all">All stock</option><option value="low">Low stock</option><option value="instock">In stock</option><option value="outofstock">Out of stock</option><option value="onbackorder">On backorder</option></select><button id="scfwc-inventory-refresh" class="scfwc-btn scfwc-btn-secondary" type="button">Refresh</button></div><div id="scfwc-inventory-list">' + loading("Loading inventory…") + "</div></section>";
        var search = document.getElementById("scfwc-inventory-search");
        var filter = document.getElementById("scfwc-inventory-filter");
        var list = document.getElementById("scfwc-inventory-list");
        var timer;
        async function load(page) {
            list.innerHTML = loading("Loading inventory…");
            try {
                var data = await api("inventory", { params: { page: page || 1, per_page: 25, filter: filter.value, search: search.value.trim() } });
                if (!data.items.length) {
                    list.innerHTML = emptyState("No inventory rows", "No products match the selected stock filter.");
                    return;
                }
                list.innerHTML = '<div class="scfwc-list-summary"><strong>' + esc(data.total) + '</strong><span>inventory rows · Low-stock threshold: ' + esc(data.low_stock_threshold) + '</span></div><div class="scfwc-table-wrap"><table class="scfwc-table"><thead><tr><th>Product</th><th>SKU</th><th>Managed</th><th>Quantity</th><th>Status</th><th></th></tr></thead><tbody>' + data.items.map(function (item) {
                    return '<tr data-inventory-row="' + item.id + '"><td><div class="scfwc-product-cell">' + imageCell(item.image, item.name) + '<div><a class="scfwc-table-primary" href="' + attr(item.dashboard_url) + '">' + esc(item.name) + '</a><small>' + esc(item.type) + (item.is_low_stock ? " · Low stock" : "") + '</small></div></div></td><td>' + esc(item.sku || "—") + '</td><td><label class="scfwc-switch"><input data-stock-manage type="checkbox" ' + (item.manage_stock ? "checked" : "") + '><span></span></label></td><td><input class="scfwc-inline-number" data-stock-quantity type="number" step="1" value="' + attr(item.stock_quantity == null ? "" : item.stock_quantity) + '"></td><td><select class="scfwc-inline-select" data-stock-status><option value="instock" ' + (item.stock_status === "instock" ? "selected" : "") + '>In stock</option><option value="outofstock" ' + (item.stock_status === "outofstock" ? "selected" : "") + '>Out of stock</option><option value="onbackorder" ' + (item.stock_status === "onbackorder" ? "selected" : "") + '>On backorder</option></select></td><td><button class="scfwc-btn scfwc-btn-secondary scfwc-btn-small" type="button" data-save-stock="' + item.id + '">Save</button></td></tr>';
                }).join("") + '</tbody></table></div>' + paginationHtml(data.page, data.total_pages);
                attachPagination(list, load);
                list.querySelectorAll("[data-save-stock]").forEach(function (button) {
                    button.addEventListener("click", async function () {
                        var row = button.closest("tr");
                        button.disabled = true;
                        button.textContent = "Saving…";
                        try {
                            await api("inventory/" + Number(button.dataset.saveStock), {
                                method: "POST",
                                body: {
                                    manage_stock: row.querySelector("[data-stock-manage]").checked,
                                    stock_quantity: row.querySelector("[data-stock-quantity]").value,
                                    stock_status: row.querySelector("[data-stock-status]").value
                                }
                            });
                            toast("success", "Stock was updated.", "Inventory saved");
                            button.textContent = "Saved";
                            setTimeout(function () { button.disabled = false; button.textContent = "Save"; }, 1000);
                        } catch (error) {
                            toast("error", error.message, "Stock update failed");
                            button.disabled = false;
                            button.textContent = "Save";
                        }
                    });
                });
            } catch (error) {
                list.innerHTML = errorState(error, "scfwc-retry-inventory");
                var retry = document.getElementById("scfwc-retry-inventory");
                if (retry) retry.addEventListener("click", function () { load(1); });
            }
        }
        search.addEventListener("input", function () { clearTimeout(timer); timer = setTimeout(function () { load(1); }, 300); });
        filter.addEventListener("change", function () { load(1); });
        document.getElementById("scfwc-inventory-refresh").addEventListener("click", function () { load(1); });
        load(1);
    }

    async function renderCustomers() {
        setTitle("Customers");
        app.innerHTML = '<section class="scfwc-page-head"><div><span>CUSTOMER DIRECTORY</span><h2>Customers</h2><p>View registered customer profiles and their WooCommerce order history.</p></div></section><section class="scfwc-panel"><div class="scfwc-toolbar"><div class="scfwc-search-field"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-4-4"></path></svg><input id="scfwc-customer-search" type="search" placeholder="Search customer name or email"></div><button id="scfwc-customer-refresh" class="scfwc-btn scfwc-btn-secondary" type="button">Refresh</button></div><div id="scfwc-customer-list">' + loading("Loading customers…") + "</div></section>";
        var search = document.getElementById("scfwc-customer-search");
        var list = document.getElementById("scfwc-customer-list");
        var timer;
        async function load(page) {
            list.innerHTML = loading("Loading customers…");
            try {
                var data = await api("customers", { params: { page: page || 1, per_page: 20, search: search.value.trim() } });
                if (!data.items.length) {
                    list.innerHTML = emptyState("No registered customers", "Registered WooCommerce customers will appear here. Guest details remain available inside orders.");
                    return;
                }
                list.innerHTML = '<div class="scfwc-info-note">' + esc(data.note || "") + '</div><div class="scfwc-list-summary"><strong>' + esc(data.total) + '</strong><span>registered customers</span></div><div class="scfwc-table-wrap"><table class="scfwc-table"><thead><tr><th>Customer</th><th>Contact</th><th>Country</th><th>Orders</th><th class="is-right">Total Spend</th><th class="is-right is-actions">Actions</th></tr></thead><tbody>' + data.items.map(function (customer) {
                    return '<tr><td><a class="scfwc-table-primary" href="' + attr(customer.dashboard_url) + '">' + esc(customer.name) + '</a><small>Customer #' + customer.id + '</small></td><td><strong>' + esc(customer.email) + '</strong><small>' + esc(customer.phone || "No phone") + '</small></td><td>' + esc(customer.country_name || "—") + '</td><td>' + esc(customer.order_count) + '</td><td class="is-right"><strong>' + esc(customer.total_formatted) + '</strong></td><td class="is-right is-actions"><a class="scfwc-btn scfwc-btn-secondary scfwc-btn-sm scfwc-btn-view-details" href="' + attr(customer.dashboard_url) + '">View Details</a></td></tr>';
                }).join("") + '</tbody></table></div>' + paginationHtml(data.page, data.total_pages);
                attachPagination(list, load);
            } catch (error) {
                list.innerHTML = errorState(error, "scfwc-retry-customers");
                var retry = document.getElementById("scfwc-retry-customers");
                if (retry) retry.addEventListener("click", function () { load(1); });
            }
        }
        search.addEventListener("input", function () { clearTimeout(timer); timer = setTimeout(function () { load(1); }, 350); });
        document.getElementById("scfwc-customer-refresh").addEventListener("click", function () { load(1); });
        load(1);
    }

    async function renderCustomerDetail(id) {
        setTitle("Customer Details");
        app.innerHTML = loading("Loading customer…");
        try {
            var data = await api("customers/" + Number(id));
            setTitle(data.summary.name);
            app.innerHTML = '<section class="scfwc-page-head"><div><a class="scfwc-back-link" href="' + attr(routeUrl("customers")) + '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5"></path><path d="m11 18-6-6 6-6"></path></svg>Back to Customers</a><span>CUSTOMER #' + data.summary.id + '</span><h2>' + esc(data.summary.name) + '</h2><p>' + esc(data.summary.email) + ' · ' + esc(data.summary.order_count) + ' orders</p></div></section><section class="scfwc-metric-grid scfwc-metric-grid-3">' + metricCard("Total Spend", data.summary.total_formatted, "revenue") + metricCard("Orders", data.summary.order_count, "orders") + metricCard("Country", data.summary.country_name || "—", "average") + '</section><section class="scfwc-detail-grid"><div class="scfwc-detail-main"><section class="scfwc-panel"><div class="scfwc-panel-head"><div><span>ORDER HISTORY</span><h3>Recent Orders</h3></div></div>' + renderOrderTable(data.orders || [], true) + '</section><section class="scfwc-panel" id="scfwc-customer-activity-panel"><div class="scfwc-panel-head"><div><span>OPERATIONAL LOG</span><h3>Recent Activity</h3></div><button type="button" class="scfwc-btn scfwc-btn-secondary scfwc-btn-small" id="scfwc-customer-activity-refresh">Refresh</button></div><div id="scfwc-customer-activity-list">' + loading("Loading activity…") + '</div></section></div><aside class="scfwc-detail-side"><section class="scfwc-panel"><div class="scfwc-panel-head"><div><span>PROFILE</span><h3>Customer Information</h3></div></div><form id="scfwc-customer-form" class="scfwc-form"><label><span>Display Name</span><input name="display_name" type="text" value="' + attr(data.display_name) + '"></label><label><span>Email</span><input name="email" type="email" readonly value="' + attr(data.email) + '"><small>Account email changes are managed by the account owner.</small></label><details open class="scfwc-address-editor"><summary>Billing Address</summary>' + addressFields(data.billing || {}, "billing") + '</details><details class="scfwc-address-editor"><summary>Delivery Address</summary>' + addressFields(data.shipping || {}, "shipping") + '</details>' + (C.permissions.edit_customers ? '<button class="scfwc-btn scfwc-btn-primary scfwc-btn-block" type="submit">Update Customer</button>' : "") + '</form></section></aside></section>';

            if (C.permissions.view_logs) loadCustomerActivity(id);
            else { var activityPanel = document.getElementById("scfwc-customer-activity-panel"); if (activityPanel) activityPanel.remove(); }
            var refreshActivityBtn = document.getElementById("scfwc-customer-activity-refresh");
            if (refreshActivityBtn) refreshActivityBtn.addEventListener("click", function () { loadCustomerActivity(id); });

            var form = document.getElementById("scfwc-customer-form");
            if (form && C.permissions.edit_customers) form.addEventListener("submit", async function (event) {
                event.preventDefault();
                var button = form.querySelector('button[type="submit"]');
                button.disabled = true;
                button.textContent = "Saving…";
                try {
                    await api("customers/" + Number(id), { method: "POST", body: { display_name: form.elements.display_name.value, billing: gatherAddress(form, "billing"), shipping: gatherAddress(form, "shipping") } });
                    toast("success", "Customer details were updated.", "Customer saved");
                    renderCustomerDetail(id);
                } catch (error) {
                    toast("error", error.message, "Customer update failed");
                    button.disabled = false;
                    button.textContent = "Update Customer";
                }
            });
        } catch (error) {
            app.innerHTML = errorState(error, "scfwc-retry-customer");
            var retry = document.getElementById("scfwc-retry-customer");
            if (retry) retry.addEventListener("click", function () { renderCustomerDetail(id); });
        }
    }

    async function loadCustomerActivity(id) {
        var container = document.getElementById("scfwc-customer-activity-list");
        if (!container) return;
        container.innerHTML = loading("Loading activity…");
        try {
            var data = await api("customers/" + Number(id) + "/activity");
            var items = data.items || [];
            if (!items.length) {
                container.innerHTML = '<div class="scfwc-compact-empty"><strong>No activity recorded</strong><p>No operational actions have been recorded for this customer yet.</p></div>';
                return;
            }
            container.innerHTML = '<div class="scfwc-activity-timeline">' + items.map(function (item) {
                var timeStr = item.created_at_display || item.created_at;
                var actor = item.user_display_name || item.user_login || (item.user_id ? "Manager #" + item.user_id : "System");
                return '<div class="scfwc-activity-item"><span class="scfwc-activity-dot"></span><div class="scfwc-activity-content"><div class="scfwc-activity-header"><strong>' + esc(item.action) + ' <span style="font-weight:400; color:#848d86;">by ' + esc(actor) + '</span></strong><time>' + esc(timeStr) + '</time></div><p class="scfwc-activity-desc">' + esc(item.summary || "No description") + '</p></div></div>';
            }).join("") + '</div>';
        } catch (err) {
            container.innerHTML = '<p class="scfwc-field-hint" style="color:var(--scfwc-danger); padding:10px 0;">Could not load activity: ' + esc(err.message) + '</p>';
        }
    }

    async function renderAnalytics() {
        setTitle("Analytics");
        var today = new Date();
        var end = today.toISOString().slice(0, 10);
        var startDate = new Date(today.getTime() - 29 * 86400000);
        var start = startDate.toISOString().slice(0, 10);
        app.innerHTML = '<section class="scfwc-page-head"><div><span>STORE PERFORMANCE</span><h2>Analytics</h2><p>Review revenue, orders, refunds, products and categories for a selected date range.</p></div></section><section class="scfwc-panel"><div class="scfwc-analytics-filters"><div class="scfwc-preset-group"><button type="button" data-days="7">7 Days</button><button type="button" data-days="30" class="is-active">30 Days</button><button type="button" data-days="90">90 Days</button></div><label><span>Start</span><input id="scfwc-analytics-start" type="date" value="' + attr(start) + '"></label><label><span>End</span><input id="scfwc-analytics-end" type="date" value="' + attr(end) + '"></label><button class="scfwc-btn scfwc-btn-primary" id="scfwc-analytics-apply" type="button">Apply</button></div></section><div id="scfwc-analytics-content">' + loading("Calculating analytics…") + "</div>";
        var content = document.getElementById("scfwc-analytics-content");
        var startInput = document.getElementById("scfwc-analytics-start");
        var endInput = document.getElementById("scfwc-analytics-end");
        async function load() {
            content.innerHTML = loading("Calculating analytics…");
            try {
                var data = await api("analytics", { params: { start: startInput.value, end: endInput.value } });
                var m = data.metrics || {};
                content.innerHTML = '<section class="scfwc-metric-grid scfwc-metric-grid-5">' + metricCard("Gross Revenue", m.gross_revenue && m.gross_revenue.formatted, "revenue") + metricCard("Net Revenue", m.net_revenue && m.net_revenue.formatted, "revenue") + metricCard("Paid Orders", m.orders, "orders") + metricCard("Average Order", m.average_order && m.average_order.formatted, "average") + metricCard("Refunds", m.refunds && m.refunds.formatted, "processing") + '</section><section class="scfwc-dashboard-grid"><article class="scfwc-panel scfwc-panel-wide"><div class="scfwc-panel-head"><div><span>' + esc(data.range.start + " — " + data.range.end) + '</span><h3>Revenue Trend</h3></div></div>' + renderBars(data.chart || [], "revenue") + '</article><article class="scfwc-panel"><div class="scfwc-panel-head"><div><span>ORDER FLOW</span><h3>Status Breakdown</h3></div></div><div class="scfwc-status-breakdown">' + (data.status_counts || []).filter(function (row) { return row.count > 0; }).map(function (row) { return '<div><span>' + esc(row.label) + '</span><strong>' + esc(row.count) + "</strong></div>"; }).join("") + '</div></article></section><section class="scfwc-dashboard-grid"><article class="scfwc-panel"><div class="scfwc-panel-head"><div><span>BEST SELLERS</span><h3>Top Products</h3></div></div>' + renderAnalyticsTable(data.top_products || [], "product") + '</article><article class="scfwc-panel"><div class="scfwc-panel-head"><div><span>CATALOG PERFORMANCE</span><h3>Top Categories</h3></div></div>' + renderAnalyticsTable(data.top_categories || [], "category") + "</article></section>";
            } catch (error) {
                content.innerHTML = errorState(error, "scfwc-retry-analytics");
                var retry = document.getElementById("scfwc-retry-analytics");
                if (retry) retry.addEventListener("click", load);
            }
        }
        document.querySelectorAll("[data-days]").forEach(function (button) {
            button.addEventListener("click", function () {
                document.querySelectorAll("[data-days]").forEach(function (b) { b.classList.toggle("is-active", b === button); });
                var days = Number(button.dataset.days || 30);
                var endDate = new Date();
                var startDate2 = new Date(endDate.getTime() - (days - 1) * 86400000);
                endInput.value = endDate.toISOString().slice(0, 10);
                startInput.value = startDate2.toISOString().slice(0, 10);
                load();
            });
        });
        document.getElementById("scfwc-analytics-apply").addEventListener("click", load);
        load();
    }

    function renderAnalyticsTable(items, type) {
        if (!items.length) return '<div class="scfwc-compact-empty"><strong>No sales data</strong><p>Sales will appear here for the selected range.</p></div>';
        return '<div class="scfwc-ranking-list">' + items.map(function (row, index) {
            var name = row.name || "Unknown";
            var content = type === "product" && row.dashboard_url ? '<a href="' + attr(row.dashboard_url) + '">' + esc(name) + "</a>" : '<strong>' + esc(name) + "</strong>";
            return '<div><span class="scfwc-rank">' + (index + 1) + '</span><span class="scfwc-ranking-copy">' + content + '<small>' + esc(row.quantity) + ' units</small></span><span class="scfwc-ranking-value">' + esc(row.revenue_formatted) + "</span></div>";
        }).join("") + "</div>";
    }

    async function renderProfile() {
        setTitle("My Profile");
        app.innerHTML = loading("Loading profile…");
        try {
            var profile = await api("profile");
            app.innerHTML = `
                <section class="scfwc-page-head">
                    <div>
                        <span>ACCOUNT</span>
                        <h2>My Profile</h2>
                        <p>Update your Store Manager identity or change your password securely.</p>
                    </div>
                </section>
                <section class="scfwc-profile-grid">
                    <article class="scfwc-panel">
                        <div class="scfwc-profile-hero">
                            <img src="${attr(profile.avatar)}" alt="">
                            <div>
                                <span>${esc((profile.roles || []).join(", "))}</span>
                                <h3>${esc(profile.display_name)}</h3>
                                <p>@${esc(profile.username)}</p>
                            </div>
                        </div>
                        <form id="scfwc-profile-form" class="scfwc-form">
                            <label>
                                <span>Display Name</span>
                                <input name="display_name" type="text" value="${attr(profile.display_name)}">
                            </label>
                            <label>
                                <span>Email</span>
                                <input name="email" type="email" value="${attr(profile.email)}">
                            </label>
                            <button class="scfwc-btn scfwc-btn-primary" type="submit">Save Profile</button>
                        </form>
                    </article>
                    <article class="scfwc-panel">
                        <div class="scfwc-panel-head">
                            <div>
                                <span>SECURITY</span>
                                <h3>Change Password</h3>
                            </div>
                        </div>
                        <form id="scfwc-password-form" class="scfwc-form">
                            <label>
                                <span>Current Password</span>
                                <input name="current_password" type="password" autocomplete="current-password" required>
                            </label>
                            <label>
                                <span>New Password</span>
                                <input name="new_password" type="password" autocomplete="new-password" minlength="10" required>
                                <small>Use at least 10 characters.</small>
                            </label>
                            <button class="scfwc-btn scfwc-btn-primary" type="submit">Update Password</button>
                        </form>
                        <div class="scfwc-info-note">Changing your password signs you out of existing WordPress sessions. You will be redirected to the Store Manager login screen.</div>
                    </article>
                </section>`;
            var form = document.getElementById("scfwc-profile-form");
            form.addEventListener("submit", async function (event) {
                event.preventDefault();
                var button = form.querySelector('button[type="submit"]');
                button.disabled = true;
                button.textContent = "Saving…";
                try {
                    var updated = await api("profile", { method: "POST", body: { display_name: form.elements.display_name.value, email: form.elements.email.value } });
                    toast("success", "Your profile was updated.", "Profile saved");
                    button.disabled = false;
                    button.textContent = "Save Profile";
                    var chip = document.querySelector(".scfwc-user-chip strong");
                    if (chip) chip.textContent = updated.display_name;
                } catch (error) {
                    toast("error", error.message, "Profile update failed");
                    button.disabled = false;
                    button.textContent = "Save Profile";
                }
            });
            var passwordForm = document.getElementById("scfwc-password-form");
            passwordForm.addEventListener("submit", async function (event) {
                event.preventDefault();
                var confirmed = await confirmAction({ title: "Change password?", message: "You will need to sign in again after the password is changed.", confirmLabel: "Change Password" });
                if (!confirmed) return;
                var button = passwordForm.querySelector('button[type="submit"]');
                button.disabled = true;
                button.textContent = "Updating…";
                try {
                    var result = await api("profile/password", { method: "POST", body: { current_password: passwordForm.elements.current_password.value, new_password: passwordForm.elements.new_password.value } });
                    toast("success", "Password updated. Redirecting to sign in…", "Password changed");
                    setTimeout(function () { window.location.href = result.login_url || C.loginUrl; }, 1200);
                } catch (error) {
                    toast("error", error.message, "Password update failed");
                    button.disabled = false;
                    button.textContent = "Update Password";
                }
            });
        } catch (error) {
            app.innerHTML = errorState(error, "scfwc-retry-profile");
            var retry = document.getElementById("scfwc-retry-profile");
            if (retry) retry.addEventListener("click", renderProfile);
        }
    }

    async function renderLogs() {
        setTitle("Audit Logs");
        if (!C.permissions.view_logs) {
            app.innerHTML = emptyState("Access Restricted", "You do not have permission to view Store Manager audit logs.");
            return;
        }
        app.innerHTML = '<section class="scfwc-page-head"><div><span>AUDIT & COMPLIANCE</span><h2>Activity Logs</h2><p>Review operational events performed by Store Managers across products, orders, inventory and customers.</p></div></section>' +
            '<section class="scfwc-panel">' +
            '<div class="scfwc-toolbar">' +
            '<div class="scfwc-search-field"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-4-4"></path></svg><input id="scfwc-log-search" type="search" placeholder="Search action, summary or user"></div>' +
            '<select id="scfwc-log-entity-type"><option value="">All entity types</option><option value="product">Products</option><option value="order">Orders</option><option value="customer">Customers</option><option value="inventory">Inventory</option><option value="auth">Auth & Security</option></select>' +
            '<input type="date" id="scfwc-log-start" style="width: auto; min-width: 140px;">' +
            '<input type="date" id="scfwc-log-end" style="width: auto; min-width: 140px;">' +
            '<button id="scfwc-log-refresh" class="scfwc-btn scfwc-btn-secondary" type="button">Refresh</button>' +
            '</div>' +
            '<div id="scfwc-log-list">' + loading("Loading audit logs…") + '</div>' +
            '</section>';

        var search = document.getElementById("scfwc-log-search");
        var entityType = document.getElementById("scfwc-log-entity-type");
        var startInput = document.getElementById("scfwc-log-start");
        var endInput = document.getElementById("scfwc-log-end");
        var list = document.getElementById("scfwc-log-list");
        var timer;

        async function load(page) {
            list.innerHTML = loading("Loading audit logs…");
            try {
                var params = {
                    page: page || 1,
                    per_page: 25,
                    search: search.value.trim(),
                    entity_type: entityType.value,
                    start_date: startInput.value,
                    end_date: endInput.value
                };
                var data = await api("logs", { params: params });
                if (!data.items || !data.items.length) {
                    list.innerHTML = emptyState("No audit log records", "No operational events match your filter criteria.");
                    return;
                }
                list.innerHTML = '<div class="scfwc-list-summary"><strong>' + esc(data.total) + '</strong><span>operational events recorded</span></div>' +
                    '<div class="scfwc-table-wrap"><table class="scfwc-table scfwc-logs-table"><thead><tr><th>Date & Time</th><th>Actor</th><th>Action</th><th>Target</th><th>Summary</th><th class="is-right is-actions">Details</th></tr></thead><tbody>' +
                    data.items.map(function (item) {
                        var entityLink = esc(item.entity_type);
                        if (item.entity_type === "order" && item.entity_id) {
                            entityLink = '<a class="scfwc-log-entity-link" href="' + attr(routeUrl("orders", item.entity_id)) + '">Order #' + esc(item.entity_id) + '</a>';
                        } else if (item.entity_type === "product" && item.entity_id) {
                            entityLink = '<a class="scfwc-log-entity-link" href="' + attr(routeUrl("products", item.entity_id)) + '">Product #' + esc(item.entity_id) + '</a>';
                        } else if (item.entity_type === "customer" && item.entity_id) {
                            entityLink = '<a class="scfwc-log-entity-link" href="' + attr(routeUrl("customers", item.entity_id)) + '">Customer #' + esc(item.entity_id) + '</a>';
                        } else if (item.entity_id) {
                            entityLink = esc(item.entity_type) + ' #' + esc(item.entity_id);
                        }
                        var actorName = item.user_login || item.user_display_name || (item.user_id ? "User #" + item.user_id : "System");
                        var initial = actorName.slice(0, 1).toUpperCase();
                        return '<tr>' +
                            '<td><span style="font-weight:600; color:#2c3b32;">' + esc(item.created_at_display || item.created_at) + '</span></td>' +
                            '<td><div class="scfwc-log-actor"><span class="scfwc-log-actor-avatar">' + esc(initial) + '</span><span>' + esc(actorName) + '</span></div></td>' +
                            '<td><span class="scfwc-log-action-badge">' + esc(item.action) + '</span></td>' +
                            '<td><div class="scfwc-log-entity">' + entityLink + '</div></td>' +
                            '<td><span>' + esc(item.summary || "—") + '</span></td>' +
                            '<td class="is-right is-actions"><button type="button" class="scfwc-btn scfwc-btn-secondary scfwc-btn-sm" data-log-context="' + attr(item.id) + '">View Details</button></td>' +
                            '</tr>';
                    }).join("") + '</tbody></table></div>' + paginationHtml(data.page, data.total_pages);

                attachPagination(list, load);

                list.querySelectorAll("[data-log-context]").forEach(function (btn) {
                    btn.addEventListener("click", function () {
                        var logId = Number(btn.dataset.logContext);
                        var item = (data.items || []).find(function (it) { return Number(it.id) === logId; });
                        if (!item) return;
                        showLogModal(item);
                    });
                });
            } catch (error) {
                list.innerHTML = errorState(error, "scfwc-retry-logs");
                var retry = document.getElementById("scfwc-retry-logs");
                if (retry) retry.addEventListener("click", function () { load(1); });
            }
        }

        search.addEventListener("input", function () { clearTimeout(timer); timer = setTimeout(function () { load(1); }, 350); });
        entityType.addEventListener("change", function () { load(1); });
        startInput.addEventListener("change", function () { load(1); });
        endInput.addEventListener("change", function () { load(1); });
        document.getElementById("scfwc-log-refresh").addEventListener("click", function () { load(1); });
        load(1);
    }

    function showLogModal(item) {
        if (!modalBackdrop || !modalContent) return;
        var parsedContext = {};
        try {
            parsedContext = typeof item.context === "string" ? JSON.parse(item.context) : (item.context || {});
        } catch (e) {
            parsedContext = {};
        }

        var actorDisplayName = item.actor_name || parsedContext.actor_display_name || item.user_login || (item.actor_user_id ? "Staff #" + item.actor_user_id : "System / Automated");
        var dateFormatted = item.date_display || item.created_at_display || item.created_at_gmt || item.created_at || "—";
        var actionLabel = (item.action || "").replace(/_/g, " ").replace(/\b\w/g, function (l) { return l.toUpperCase(); });

        var prevStatus = parsedContext.previous_status || parsedContext.from_status || "";
        var newStatus = parsedContext.new_status || parsedContext.to_status || "";
        var orderNum = parsedContext.order_number || (parsedContext.order_id ? String(parsedContext.order_id) : "") || (item.order_id ? String(item.order_id) : "") || (item.entity_type === "order" && item.entity_id ? String(item.entity_id) : "");
        var source = parsedContext.source || "dashboard";

        // Safe fallback parser for historical logs where context was recorded as empty {}
        if (!orderNum || !newStatus) {
            var orderMatch = (item.summary || "").match(/Changed order #?(\d+) status from (\w+) to (\w+)/i);
            if (orderMatch) {
                if (!orderNum) orderNum = orderMatch[1];
                if (!prevStatus) prevStatus = orderMatch[2];
                if (!newStatus) newStatus = orderMatch[3];
            }
        }

        var entityHtml = esc(item.entity_type || "") + (item.entity_id ? " #" + item.entity_id : "");
        if (item.entity_type === "order" && (item.order_id || orderNum)) {
            var oId = item.order_id || orderNum;
            entityHtml = '<a class="scfwc-log-entity-link" href="' + attr(routeUrl("orders", oId)) + '">Order #' + esc(orderNum || oId) + '</a>';
        } else if (item.entity_type === "product" && (item.product_id || item.entity_id)) {
            var pId = item.product_id || item.entity_id;
            entityHtml = '<a class="scfwc-log-entity-link" href="' + attr(routeUrl("products", pId)) + '">Product #' + esc(pId) + '</a>';
        } else if (item.entity_type === "customer" && (item.customer_id || item.entity_id)) {
            var cId = item.customer_id || item.entity_id;
            entityHtml = '<a class="scfwc-log-entity-link" href="' + attr(routeUrl("customers", cId)) + '">Customer #' + esc(cId) + '</a>';
        }

        var statusTransitionHtml = "";
        if (prevStatus || newStatus) {
            statusTransitionHtml = '<div class="scfwc-log-status-arrow">' +
                '<span class="scfwc-status-badge is-' + attr(prevStatus) + '">' + esc(prevStatus || "none") + '</span>' +
                '<svg viewBox="0 0 24 24" width="14" height="14" style="stroke: #526357; fill: none; stroke-width: 2; margin: 0 4px;"><polyline points="9 18 15 12 9 6"></polyline></svg>' +
                '<span class="scfwc-status-badge is-' + attr(newStatus) + '">' + esc(newStatus) + '</span>' +
                '</div>';
        }

        var contextFormatted = JSON.stringify(parsedContext, null, 2);

        modalContent.innerHTML = '<div class="scfwc-log-modal-card" style="padding: 24px;">' +
            '<div style="display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 8px;">' +
            '<h2 style="margin: 0; font-family: Georgia, serif; font-size: 20px; color: var(--scfwc-green);">' + esc(actionLabel) + '</h2>' +
            '<span class="scfwc-log-action-badge">' + esc(item.action) + '</span>' +
            '</div>' +
            '<div style="padding: 10px 14px; margin-bottom: 16px; border-radius: 6px; background: #f3f6f4; border-left: 3px solid var(--scfwc-green); font-size: 13px; font-weight: 600; color: #1e2c22;">' + esc(item.summary || "") + '</div>' +
            '<table class="scfwc-log-table">' +
            '<tbody>' +
            '<tr><th>Actor / Staff</th><td><strong>' + esc(actorDisplayName) + '</strong>' + (item.actor_user_id ? ' <span style="font-size: 11px; color: #6b776f;">(ID: ' + item.actor_user_id + ')</span>' : '') + '</td></tr>' +
            '<tr><th>Target Entity</th><td>' + entityHtml + '</td></tr>' +
            (statusTransitionHtml ? '<tr><th>Status Change</th><td>' + statusTransitionHtml + '</td></tr>' : '') +
            (parsedContext.order_total != null ? '<tr><th>Order Total</th><td>' + esc(parsedContext.order_total + (parsedContext.currency ? " " + parsedContext.currency : "")) + '</td></tr>' : '') +
            '<tr><th>Timestamp</th><td>' + esc(dateFormatted) + '</td></tr>' +
            '<tr><th>Source</th><td><span style="text-transform: capitalize;">' + esc(source) + '</span></td></tr>' +
            '</tbody>' +
            '</table>' +
            '<details class="scfwc-log-context-details">' +
            '<summary>Event Payload & Raw Context</summary>' +
            '<pre class="scfwc-log-json-pre">' + esc(contextFormatted) + '</pre>' +
            '</details>' +
            '<div style="margin-top: 20px; text-align: right;"><button type="button" class="scfwc-btn scfwc-btn-secondary" id="scfwc-close-log-modal">Close</button></div>' +
            '</div>';
        modalBackdrop.hidden = false;
        document.body.classList.add("scfwc-modal-open");
        var closeBtn = document.getElementById("scfwc-close-log-modal");
        if (closeBtn) closeBtn.addEventListener("click", closeModal);
    }

    function renderNotFound() {
        setTitle("Not Found");
        app.innerHTML = emptyState("Dashboard section not found", "Use the navigation to return to a supported Store Manager section.", '<a class="scfwc-btn scfwc-btn-primary" href="' + attr(routeUrl("dashboard")) + '">Return to Dashboard</a>');
    }

    async function boot() {
        initShell();
        setTitle(titles[C.section] || "Store Manager");
        switch (C.section) {
            case "dashboard": return renderDashboard();
            case "orders": return renderOrders();
            case "order-detail": return renderOrderDetail(C.itemId);
            case "products": return renderProducts();
            case "product-edit": return renderProductForm(C.itemId);
            case "inventory": return renderInventory();
            case "customers": return renderCustomers();
            case "customer-detail": return renderCustomerDetail(C.itemId);
            case "analytics": return renderAnalytics();
            case "logs": return renderLogs();
            case "profile": return renderProfile();
            default: return renderNotFound();
        }
    }

    boot();
})();
