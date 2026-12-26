// Renders any page element to a PDF whose pages sit on the clinic letterhead uploaded in
// Settings > Clinic, then downloads or prints it. Config comes from window.CLINIC_LETTERHEAD
// (see includes/letterhead_config.php).
(function () {
    const PT_PER_MM = 72 / 25.4;
    const PX_PER_MM = 96 / 25.4;
    const A4_PT = [595.28, 841.89];
    const SIDE_MM = 10;
    const PLAIN_TOP_MM = 10;
    const PLAIN_BOTTOM_MM = 8;
    const HTML2PDF_SRC = 'https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js';
    const PDFLIB_SRC = 'https://cdn.jsdelivr.net/npm/pdf-lib@1.17.1/dist/pdf-lib.min.js';

    const config = () => window.CLINIC_LETTERHEAD || {};

    function notify(message, type) {
        if (typeof window.showToast === 'function') window.showToast(message, type || 'success');
        else if (type === 'error') alert(message);
    }

    const scriptLoads = {};
    function loadScript(src, isReady) {
        if (isReady()) return Promise.resolve();
        if (!scriptLoads[src]) {
            scriptLoads[src] = new Promise((resolve, reject) => {
                const s = document.createElement('script');
                s.src = src;
                s.onload = () => isReady() ? resolve() : reject(new Error('Failed to load ' + src));
                s.onerror = () => { delete scriptLoads[src]; reject(new Error('Failed to load ' + src)); };
                document.head.appendChild(s);
            });
        }
        return scriptLoads[src];
    }

    function loadLibraries() {
        return Promise.all([
            loadScript(HTML2PDF_SRC, () => typeof window.html2pdf !== 'undefined'),
            loadScript(PDFLIB_SRC, () => !!window.PDFLib)
        ]).then(() => window.PDFLib);
    }

    let letterheadBytes = null;
    async function loadLetterhead(PDFLib) {
        const url = config().url;
        if (!url) return null;
        try {
            if (!letterheadBytes) {
                letterheadBytes = fetch(url, { credentials: 'same-origin' }).then(r => {
                    if (!r.ok) throw new Error('Letterhead not found');
                    return r.arrayBuffer();
                });
            }
            const bytes = await letterheadBytes;
            return await PDFLib.PDFDocument.load(bytes.slice(0), { ignoreEncryption: true });
        } catch (err) {
            letterheadBytes = null;
            console.error(err);
            notify('Letterhead could not be loaded, generating without it.', 'error');
            return null;
        }
    }

    function injectBaseStyles() {
        if (document.getElementById('lh-pdf-base-styles')) return;
        const style = document.createElement('style');
        style.id = 'lh-pdf-base-styles';
        style.textContent = `
            .lh-pdf-holder { position: fixed; left: -10000px; top: 0; }
            .lh-pdf-page { box-sizing: border-box; padding: 4mm; color: #0f172a; font-family: 'Open Sans', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif !important; background: transparent; }
            .lh-pdf-page *:not(i):not([class*="fa-"]) { font-family: 'Open Sans', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif !important; }
            .lh-pdf-page .print-only-title { display: block !important; visibility: visible !important; margin: 0 0 12px; padding: 0 0 8px; border-bottom: 1px solid #cbd5e1; }
            .lh-pdf-page .print-only-title h3 { margin: 0; font-size: 1.45rem; color: var(--theme-primary, #0f172a); }
            .lh-pdf-page [class*="print-header"] { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
            .lh-pdf-page [class*="print-clinic"] { text-align: right; color: var(--theme-primary, #0f172a); font-size: 0.9rem; }
            .lh-pdf-page .table-responsive { overflow: visible !important; }
            .lh-pdf-part { display: flow-root; }
            .lh-pdf-page table.lh-pdf-table { width: 100% !important; min-width: 0 !important; table-layout: auto; border-collapse: collapse; }
            .lh-pdf-page table.lh-pdf-table th,
            .lh-pdf-page table.lh-pdf-table td { border: 1px solid #cbd5e1; padding: 10px 10px !important; font-size: 16px !important; line-height: 1.45 !important; color: #000; white-space: normal !important; word-break: normal !important; overflow-wrap: break-word; letter-spacing: 0 !important; vertical-align: top; }
            .lh-pdf-page table.lh-pdf-table th { background: #f1f5f9; font-size: 14.5px !important; font-weight: 700; }
        `;
        document.head.appendChild(style);
    }

    // Reuses the page's @media print rules for the PDF render. With `scope`, only rules whose
    // selectors start with it are taken (e.g. 'body.printing-x #area'); otherwise rules from
    // the page's inline <style> tags are taken, minus html/body ones.
    function collectPrintCss(scope) {
        const out = [];
        const rewrite = sel => {
            if (scope) return sel.startsWith(scope) ? '.lh-pdf-page' + sel.slice(scope.length) : null;
            if (/^(html|body)\b/.test(sel)) return null;
            return '.lh-pdf-page ' + sel;
        };
        const walk = (rules, inPrint) => {
            Array.from(rules).forEach(rule => {
                if (rule.type === CSSRule.MEDIA_RULE) {
                    walk(rule.cssRules, inPrint || /\bprint\b/.test(rule.media.mediaText));
                    return;
                }
                if (!inPrint || rule.type !== CSSRule.STYLE_RULE) return;
                const selectors = rule.selectorText.split(',').map(s => rewrite(s.trim())).filter(Boolean);
                if (selectors.length) out.push(selectors.join(', ') + ' { ' + rule.style.cssText + ' }');
            });
        };
        Array.from(document.styleSheets).forEach(sheet => {
            if (!scope && !(sheet.ownerNode && sheet.ownerNode.tagName === 'STYLE')) return;
            let rules;
            try { rules = sheet.cssRules; } catch (e) { return; }
            if (rules) walk(rules, false);
        });
        return out.join('\n');
    }

    // Drops "Active" columns, and "Status" columns that only hold on/off toggles, since the
    // toggles don't render in the PDF and would leave the column empty.
    function removeStatusColumns(root) {
        root.querySelectorAll('table').forEach(table => {
            const head = table.tHead && table.tHead.rows[table.tHead.rows.length - 1];
            if (!head) return;
            const allRows = Array.from(table.rows).filter(r => r.cells.length === head.cells.length);
            Array.from(head.cells).map((th, i) => i).reverse().forEach(i => {
                const label = head.cells[i].textContent.trim().toLowerCase();
                const hasToggle = () => allRows.some(r => r.cells[i].querySelector('.ios-switch, input[type=checkbox]'));
                if (label === 'active' || label === 'is active' || (label === 'status' && hasToggle())) {
                    allRows.forEach(r => r.deleteCell(i));
                }
            });
        });
    }

    // Drops columns with no data in any body row, so the remaining columns get the width and
    // the table doesn't need to be scaled down as much. Footer cells spanning the column shrink.
    function removeEmptyColumns(root) {
        const isBlank = cell => !cell.textContent.trim() && !cell.querySelector('img, svg, i');
        const cellAt = (row, col) => {
            let start = 0;
            for (const cell of row.cells) {
                if (col < start + cell.colSpan) return cell;
                start += cell.colSpan;
            }
            return null;
        };
        root.querySelectorAll('table').forEach(table => {
            if (!table.tHead || table.tHead.rows.length !== 1) return;
            const head = table.tHead.rows[0];
            const bodyRows = Array.from(table.tBodies).flatMap(tb => Array.from(tb.rows));
            const otherRows = table.tFoot ? Array.from(table.tFoot.rows) : [];
            const spans = row => Array.from(row.cells).some(c => c.colSpan > 1);
            if (!bodyRows.length || spans(head) || bodyRows.some(spans)) return;
            for (let col = head.cells.length - 1; col >= 0; col--) {
                if (!bodyRows.every(r => { const c = cellAt(r, col); return !c || isBlank(c); })) continue;
                if (otherRows.some(r => { const c = cellAt(r, col); return c && c.colSpan === 1 && !isBlank(c); })) continue;
                [head, ...bodyRows, ...otherRows].forEach(r => {
                    const c = cellAt(r, col);
                    if (!c) return;
                    if (c.colSpan > 1) c.colSpan -= 1;
                    else c.remove();
                });
            }
        });
    }

    function prepareClone(source, hasLetterhead, mode) {
        const clone = source.cloneNode(true);
        clone.removeAttribute('id');
        clone.classList.remove('d-none');
        removeStatusColumns(clone);
        if (mode === 'table') removeEmptyColumns(clone);
        clone.querySelectorAll('.print-only-title, .print-only, .d-print-block').forEach(el => el.classList.remove('d-none'));
        clone.querySelectorAll('.no-print, .d-print-none, .ios-switch, .dropdown, button, .btn, script, template').forEach(el => el.remove());
        clone.querySelectorAll('th i[class*="fa-"]').forEach(el => el.remove());
        if (hasLetterhead) clone.querySelectorAll('[class*="print-clinic"], .lh-hide-with-letterhead').forEach(el => el.remove());
        clone.querySelectorAll('a').forEach(a => {
            if (mode === 'table' || !a.children.length) a.replaceWith(document.createTextNode(a.textContent.trim()));
            else a.removeAttribute('href');
        });
        clone.querySelectorAll('select').forEach(sel => {
            const opt = sel.options[sel.selectedIndex];
            sel.replaceWith(document.createTextNode(opt ? opt.text : ''));
        });
        clone.querySelectorAll('input:not([type=checkbox]):not([type=radio]):not([type=hidden]), textarea').forEach(input => {
            const span = document.createElement('span');
            span.textContent = input.value;
            input.replaceWith(span);
        });
        return clone;
    }

    // Server-paginated lists only render the current page, so the full list is re-fetched with
    // ?print_all=1 (see list_per_page() in config/helper.php) and the same element taken from it.
    async function loadAllRecords(selector, fallback) {
        if (typeof selector !== 'string' || !document.querySelector('.table-pagination-wrap')) return fallback;
        try {
            const url = new URL(window.location.href);
            url.searchParams.delete('page');
            url.searchParams.set('print_all', '1');
            const res = await fetch(url.toString(), { credentials: 'same-origin' });
            if (!res.ok) return fallback;
            const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
            const full = doc.querySelector(selector);
            return full ? document.importNode(full, true) : fallback;
        } catch (err) {
            console.error(err);
            return fallback;
        }
    }

    function removeHidden(root) {
        Array.from(root.querySelectorAll('*')).forEach(el => {
            if (el.isConnected && getComputedStyle(el).display === 'none') el.remove();
        });
    }

    // html2canvas clips anything past the page width, so tables whose columns can't wrap enough
    // to fit get their cell padding, then their text, scaled down until they do.
    function fitWideTables(root) {
        root.querySelectorAll('table').forEach(table => {
            const parent = table.parentElement;
            if (!parent) return;
            const tooWide = () => table.offsetWidth > parent.clientWidth + 1;
            for (let pad = 8; pad >= 3 && tooWide(); pad--) {
                table.querySelectorAll('th, td').forEach(cell => {
                    cell.style.setProperty('padding-left', pad + 'px', 'important');
                    cell.style.setProperty('padding-right', pad + 'px', 'important');
                });
            }
            for (let i = 0; i < 12 && tooWide(); i++) {
                table.querySelectorAll('th, td').forEach(cell => {
                    const cs = getComputedStyle(cell);
                    cell.style.setProperty('font-size', (parseFloat(cs.fontSize) * 0.93) + 'px', 'important');
                    cell.style.setProperty('padding-left', (parseFloat(cs.paddingLeft) * 0.85) + 'px', 'important');
                    cell.style.setProperty('padding-right', (parseFloat(cs.paddingRight) * 0.85) + 'px', 'important');
                });
            }
        });
    }

    function createPage(widthMm, extraClass) {
        const page = document.createElement('div');
        page.className = 'lh-pdf-page' + (extraClass ? ' ' + extraClass : '');
        page.style.setProperty('width', widthMm + 'mm', 'important');
        return page;
    }

    function createTitleHeader(title, hasLetterhead) {
        const cfg = config();
        const wrap = document.createElement('div');
        wrap.className = 'print-only-title';
        const head = document.createElement('div');
        head.className = 'lh-pdf-print-header';
        const left = document.createElement('div');
        const h3 = document.createElement('h3');
        h3.textContent = title || '';
        left.appendChild(h3);
        head.appendChild(left);
        if (!hasLetterhead && cfg.clinicName) {
            const clinic = document.createElement('div');
            clinic.className = 'lh-pdf-print-clinic';
            const name = document.createElement('div');
            name.style.fontWeight = '700';
            name.textContent = cfg.clinicName;
            clinic.appendChild(name);
            if (cfg.clinicPhone) {
                const phone = document.createElement('div');
                phone.style.color = '#334155';
                phone.textContent = cfg.clinicPhone;
                clinic.appendChild(phone);
            }
            head.appendChild(clinic);
        }
        wrap.appendChild(head);
        return wrap;
    }

    function mainTable(root) {
        let best = null;
        let bestRows = 0;
        root.querySelectorAll('table').forEach(table => {
            const rows = Array.from(table.tBodies).reduce((n, tb) => n + tb.rows.length, 0);
            if (rows > bestRows) { best = table; bestRows = rows; }
        });
        return best;
    }

    // Lays out a data table across pages: the title header and content above the table go on the
    // first page, the table's column headings repeat on every page, content below it (totals etc.)
    // goes on the last page.
    function buildTablePages(holder, clone, opts, hasLetterhead, widthMm, heightMm) {
        const measure = createPage(widthMm, opts.pageClass);
        const body = document.createElement('div');
        body.appendChild(clone);
        measure.appendChild(body);
        holder.appendChild(measure);
        removeHidden(measure);

        let header = body.querySelector('.print-only-title');
        if (header) header.remove();
        if (!header || !header.querySelector('[class*="print-header"]')) header = createTitleHeader(opts.title, hasLetterhead);
        body.querySelectorAll('table').forEach(t => t.classList.add('lh-pdf-table'));
        fitWideTables(body);

        const table = mainTable(body);
        if (!table) {
            measure.insertBefore(header, body);
            return { container: measure, flow: true };
        }

        const beforeRange = document.createRange();
        beforeRange.setStart(body, 0);
        beforeRange.setEndBefore(table);
        const before = document.createElement('div');
        before.className = 'lh-pdf-part';
        before.appendChild(beforeRange.extractContents());

        const afterRange = document.createRange();
        afterRange.setStartAfter(table);
        afterRange.setEnd(body, body.childNodes.length);
        const after = document.createElement('div');
        after.className = 'lh-pdf-part';
        after.appendChild(afterRange.extractContents());

        table.setAttribute('data-lh-main', '1');
        const rows = Array.from(table.tBodies).flatMap(tb => Array.from(tb.rows));
        const shell = document.createElement('div');
        shell.className = 'lh-pdf-part';
        while (body.firstChild) shell.appendChild(body.firstChild);
        const headerPart = document.createElement('div');
        headerPart.className = 'lh-pdf-part';
        headerPart.appendChild(header);
        measure.replaceChildren(headerPart, before, shell, after);

        const style = getComputedStyle(measure);
        const available = heightMm * PX_PER_MM - parseFloat(style.paddingTop) - parseFloat(style.paddingBottom) - 10;
        const heightOf = el => el.getBoundingClientRect().height;
        const rowHeights = new Map(rows.map(r => [r, heightOf(r)]));
        const headerH = heightOf(headerPart);
        const beforeH = heightOf(before);
        const afterH = after.textContent.trim() || after.querySelector('img, table') ? heightOf(after) : 0;
        const shellBase = heightOf(shell) - rows.reduce((sum, r) => sum + rowHeights.get(r), 0);

        const chunks = [[]];
        let used = headerH + beforeH + shellBase;
        rows.forEach(row => {
            const h = rowHeights.get(row);
            if (chunks[chunks.length - 1].length && used + h > available) {
                chunks.push([]);
                used = shellBase;
            }
            chunks[chunks.length - 1].push(row);
            used += h;
        });
        const last = chunks[chunks.length - 1];
        if (afterH && used + afterH > available && last.length > 1) {
            const moved = [];
            while (last.length > 1 && used + afterH > available) {
                const row = last.pop();
                used -= rowHeights.get(row);
                moved.unshift(row);
            }
            chunks.push(moved);
        }

        const container = document.createElement('div');
        chunks.forEach((chunk, i) => {
            const page = createPage(widthMm, (opts.pageClass || '') + (i > 0 ? ' lh-pdf-break' : ''));
            if (i === 0) {
                page.appendChild(headerPart.cloneNode(true));
                page.appendChild(before.cloneNode(true));
            }
            const part = shell.cloneNode(true);
            const pageTable = part.querySelector('table[data-lh-main]');
            const bodies = Array.from(pageTable.tBodies);
            bodies.slice(1).forEach(tb => tb.remove());
            bodies[0].replaceChildren(...chunk);
            if (i < chunks.length - 1 && pageTable.tFoot) pageTable.tFoot.remove();
            page.appendChild(part);
            if (i === chunks.length - 1) page.appendChild(after.cloneNode(true));
            container.appendChild(page);
        });
        measure.remove();
        holder.appendChild(container);
        return { container, flow: false };
    }

    function buildDocumentPage(holder, clone, opts, hasLetterhead, widthMm) {
        const page = createPage(widthMm, opts.pageClass);
        if (opts.title) page.appendChild(createTitleHeader(opts.title, hasLetterhead));
        page.appendChild(clone);
        holder.appendChild(page);
        removeHidden(page);
        fitWideTables(page);
        return { container: page, flow: true };
    }

    function html2pdfOptions(widthMm, heightMm, transparent) {
        return {
            margin: 0,
            image: { type: transparent ? 'png' : 'jpeg', quality: 0.98 },
            html2canvas: { scale: 2, useCORS: true, scrollX: 0, scrollY: 0, backgroundColor: transparent ? null : '#ffffff' },
            jsPDF: { unit: 'mm', format: [widthMm, heightMm], orientation: widthMm > heightMm ? 'landscape' : 'portrait' },
            pagebreak: { mode: ['css', 'legacy'], avoid: ['tr', 'img', '.lh-avoid-break'] }
        };
    }

    function renderToPdf(container, widthMm, heightMm, transparent) {
        return window.html2pdf().set(html2pdfOptions(widthMm, heightMm, transparent)).from(container).outputPdf('arraybuffer');
    }

    // Pre-paginated pages are captured one canvas each, so a page that ends up slightly taller
    // than the body area is scaled to fit instead of spilling onto an extra blank page.
    async function renderPagesToCanvases(container, widthMm, heightMm, transparent) {
        const canvases = [];
        for (const page of Array.from(container.children)) {
            canvases.push(await window.html2pdf().set(html2pdfOptions(widthMm, heightMm, transparent)).from(page).toCanvas().get('canvas'));
        }
        return canvases;
    }

    /**
     * Builds the PDF bytes for an element.
     * opts.title      Title shown at the top of each page (table mode, or document mode if set).
     * opts.mode       'table' (paginate the main table, repeat its header) or 'document' (free flow).
     * opts.printCss   true to reuse the page's inline @media print rules, or a selector prefix
     *                 whose @media print rules (from any stylesheet) should apply.
     * opts.pageClass  Extra classes for each rendered page.
     */
    async function build(source, opts) {
        opts = Object.assign({ mode: 'table', title: '' }, opts || {});
        let el = typeof source === 'string' ? document.querySelector(source) : source;
        if (!el) throw new Error('Printable element not found');
        if (opts.mode === 'table') el = await loadAllRecords(source, el);

        const PDFLib = await loadLibraries();
        const lhDoc = await loadLetterhead(PDFLib);
        const cfg = config();
        const [pageWPt, pageHPt] = lhDoc ? [lhDoc.getPage(0).getWidth(), lhDoc.getPage(0).getHeight()] : A4_PT;
        const topMm = lhDoc ? Number(cfg.topMm) || 45 : PLAIN_TOP_MM;
        const bottomMm = lhDoc ? Number(cfg.bottomMm) || 30 : PLAIN_BOTTOM_MM;
        const bodyWMm = pageWPt / PT_PER_MM - SIDE_MM * 2;
        const bodyHMm = pageHPt / PT_PER_MM - topMm - bottomMm;

        injectBaseStyles();
        let printStyle = null;
        if (opts.printCss) {
            printStyle = document.createElement('style');
            printStyle.textContent = collectPrintCss(opts.printCss === true ? '' : opts.printCss);
            document.head.appendChild(printStyle);
        }
        const holder = document.createElement('div');
        holder.className = 'lh-pdf-holder';
        document.body.appendChild(holder);

        let contentBytes = null;
        let pageCanvases = null;
        try {
            const clone = prepareClone(el, !!lhDoc, opts.mode);
            const { container, flow } = opts.mode === 'document'
                ? buildDocumentPage(holder, clone, opts, !!lhDoc, bodyWMm)
                : buildTablePages(holder, clone, opts, !!lhDoc, bodyWMm, bodyHMm);
            if (flow) contentBytes = await renderToPdf(container, bodyWMm, bodyHMm, !!lhDoc);
            else pageCanvases = await renderPagesToCanvases(container, bodyWMm, bodyHMm, !!lhDoc);
        } finally {
            holder.remove();
            if (printStyle) printStyle.remove();
        }

        const out = await PDFLib.PDFDocument.create();
        const letterheadPage = lhDoc ? await out.embedPage(lhDoc.getPage(0)) : null;
        const bodyX = SIDE_MM * PT_PER_MM;
        const bodyY = bottomMm * PT_PER_MM;
        const bodyWPt = bodyWMm * PT_PER_MM;
        const bodyHPt = bodyHMm * PT_PER_MM;
        const addPage = () => {
            const page = out.addPage([pageWPt, pageHPt]);
            if (letterheadPage) page.drawPage(letterheadPage, { x: 0, y: 0, width: pageWPt, height: pageHPt });
            return page;
        };

        if (pageCanvases) {
            for (const canvas of pageCanvases) {
                if (!canvas.width || !canvas.height) continue;
                const image = lhDoc
                    ? await out.embedPng(canvas.toDataURL('image/png'))
                    : await out.embedJpg(canvas.toDataURL('image/jpeg', 0.98));
                const fullH = bodyWPt * canvas.height / canvas.width;
                const scale = Math.min(1, bodyHPt / fullH);
                const w = bodyWPt * scale;
                const h = fullH * scale;
                addPage().drawImage(image, { x: bodyX, y: bodyY + bodyHPt - h, width: w, height: h });
            }
            return out.save();
        }

        const contentDoc = await PDFLib.PDFDocument.load(contentBytes);
        const bodyPages = await out.embedPdf(contentBytes, contentDoc.getPageIndices());
        bodyPages.forEach(bodyPage => {
            addPage().drawPage(bodyPage, { x: bodyX, y: bodyY, width: bodyWPt, height: bodyHPt });
        });
        return out.save();
    }

    function downloadBytes(bytes, filename) {
        const url = URL.createObjectURL(new Blob([bytes], { type: 'application/pdf' }));
        const a = document.createElement('a');
        a.href = url;
        a.download = filename || 'document.pdf';
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 10000);
    }

    function printBytes(bytes) {
        const url = URL.createObjectURL(new Blob([bytes], { type: 'application/pdf' }));
        const frame = document.createElement('iframe');
        frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;';
        frame.onload = () => {
            setTimeout(() => {
                try {
                    frame.contentWindow.focus();
                    frame.contentWindow.print();
                } catch (e) {
                    window.open(url, '_blank');
                }
            }, 300);
            setTimeout(() => { frame.remove(); URL.revokeObjectURL(url); }, 60000);
        };
        frame.src = url;
        document.body.appendChild(frame);
    }

    let busy = false;
    async function run(action, source, opts, filename) {
        if (busy) return;
        busy = true;
        notify(action === 'print' ? 'Preparing print...' : 'Generating and downloading PDF...');
        try {
            const bytes = await build(source, opts);
            if (action === 'print') printBytes(bytes);
            else downloadBytes(bytes, filename);
        } catch (err) {
            console.error(err);
            notify(action === 'print' ? 'Unable to prepare print.' : 'Unable to generate PDF.', 'error');
        } finally {
            busy = false;
        }
    }

    window.LetterheadPdf = {
        build,
        downloadBytes,
        printBytes,
        download: (source, filename, opts) => run('download', source, opts, filename),
        print: (source, opts) => run('print', source, opts)
    };

    window.downloadTableAsPDF = function (elementSelector, filename, docTitle) {
        return run('download', elementSelector, { mode: 'table', title: docTitle || '' }, filename || 'document.pdf');
    };

    window.printTableAsPDF = function (elementSelector, filename, docTitle) {
        return run('print', elementSelector, { mode: 'table', title: docTitle || '' });
    };
})();
