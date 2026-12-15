/* Reporting is read-only. Work is split into pages to keep requests short on shared hosting. */
(async () => {
    'use strict';
    const cfg = window.ocaAtlasSales;
    const box = document.getElementById('oca-atlas-sales');
    if (!cfg || !box) return;
    const totals = new Map();
    function parseMoney(value, currency) {
        try { return new Intl.NumberFormat(cfg.locale, {style:'currency',currency}).format(value); }
        catch { return value.toFixed(2) + ' ' + currency; }
    }
    function row(parent, data, heading = false) {
        const tr = document.createElement('tr');
        for (const cell of data) {
            const td = document.createElement(heading ? 'th' : 'td');
            td.textContent = cell;
            if (heading) td.scope = 'col';
            tr.appendChild(td);
        }
        parent.appendChild(tr);
    }
    try {
        let pages = 1;
        for (let page = 1; page <= pages; page++) {
            const body = new URLSearchParams({action:'oca_atlas_sales', _ajax_nonce: cfg.nonce, days:cfg.days, from: cfg.from, to:cfg.to, country:cfg.country, page_num:String(page)});
            const response = await fetch(cfg.endpoint, {method:'POST',credentials:'same-origin',body});
            const data = await response.json();
            if (!response.ok || !data.success) throw new Error('Zamówienia niedostępne.');
            if (page === 1) pages = Math.max(1, Number(data.data.pages));
            for (const [currency, periods] of Object.entries(data.data.totals)) {
                if (!totals.has(currency)) totals.set(currency, {current:{count:0,gross:0,refund:0},prior:{count:0,gross:0,refund:0}});
                for (const [period, amounts] of Object.entries(periods)) {
                    const bucket = totals.get(currency)[period];
                    if (!bucket) continue;
                    for (const key of ['count','gross','refund']) bucket[key] += Number(amounts[key]);
                }
            }
            box.textContent = 'Wczytano stronę ' + page + ' z ' + pages + '.';
        }
        box.replaceChildren();
        if (!totals.size) {
            box.textContent = 'Brak opłaconych zamówień w obu porównywanych okresach.';
            return;
        }
        const table = document.createElement('table');
        table.className = 'widefat striped';
        const head = table.createTHead();
        row(head, ['Waluta','Okres','Opłacone','Wartość brutto','Zwroty','Po zwrotach','Średnia po zwrotach'], true);
        const tBody = table.createTBody();
        for (const [currency, periods] of totals) {
            for (const key of ['current','prior']) {
                const r = periods[key];
                const net = r.gross - r.refund;
                row(tBody,[currency,key === 'current' ? cfg.from + ' – ' + cfg.to : cfg.prior, r.count,
                    ...[r.gross, r.refund, net].map(x => parseMoney(x,currency)),
                    r.count ? parseMoney(net / r.count,currency) : '—']);
            }
        }
        box.style.overflowX = 'auto';
        box.appendChild(table);
    } catch {
        box.textContent = 'Nie udało się odczytać całego raportu. Odśwież stronę, aby ponowić próbę.';
    }
})();
