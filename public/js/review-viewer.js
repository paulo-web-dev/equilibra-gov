// Conferência lado a lado: PDF.js (local, public/vendor/pdfjs) à esquerda,
// campos à direita. Clicar num campo abre o documento da evidência na página
// indicada e destaca o trecho quando o PDF tem texto.

const root = document.getElementById('pdf-viewer');

if (root) {
    const pdfjs = await import(root.dataset.pdfjs);
    pdfjs.GlobalWorkerOptions.workerSrc = root.dataset.worker;

    const el = (id) => document.getElementById(id);
    const select = el('pdf-doc');
    const status = el('pdf-status');
    const scroller = el('pdf-scroll');
    const pageBox = el('pdf-page');
    const canvas = el('pdf-canvas');
    const textBox = el('pdf-text');

    const state = { docId: null, pdf: null, page: 1, zoom: 1, excerpt: null, renderTask: null, textLayer: null };
    const cache = new Map();

    const say = (message) => { status.textContent = message; };

    function load(docId) {
        if (!cache.has(docId)) {
            const option = select.querySelector(`option[value="${docId}"]`);
            if (!option) return Promise.resolve(null);
            cache.set(docId, pdfjs.getDocument({
                url: option.dataset.url,
                cMapUrl: root.dataset.cmaps,
                cMapPacked: true,
                standardFontDataUrl: root.dataset.fonts,
                disableRange: true,
                disableStream: true,
                isEvalSupported: false,
            }).promise);
        }
        return cache.get(docId);
    }

    // Accents, case and spaces out: the excerpt is matched character by character.
    const compact = (text) => text.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9%$,.\/-]/g, '');

    function highlight(excerpt) {
        if (!state.textLayer || !excerpt) return null;
        const divs = state.textLayer.textDivs;
        const items = state.textLayer.textContentItemsStr;
        let text = '';
        const owner = [];
        divs.forEach((div, i) => {
            const part = compact(items[i] || '');
            text += part;
            for (let k = 0; k < part.length; k++) owner.push(i);
        });
        if (text.length === 0) return 'sem-texto';

        const wanted = compact(excerpt);
        for (const size of [wanted.length, 160, 80, 40, 20]) {
            if (size > wanted.length || size < Math.min(12, wanted.length)) continue;
            const needle = wanted.slice(0, size);
            const at = text.indexOf(needle);
            if (at === -1) continue;
            const first = owner[at];
            const last = owner[at + needle.length - 1];
            let firstEl = null;
            for (let i = first; i <= last; i++) {
                divs[i].classList.add('evidence-mark');
                firstEl ??= divs[i];
            }
            return firstEl;
        }
        return null;
    }

    async function render() {
        if (!state.pdf) return;
        state.renderTask?.cancel();
        state.textLayer?.cancel();
        const page = await state.pdf.getPage(state.page);
        const base = page.getViewport({ scale: 1 });
        const scale = Math.max(0.3, ((scroller.clientWidth - 24) / base.width) * state.zoom);
        const viewport = page.getViewport({ scale });
        const ratio = window.devicePixelRatio || 1;

        canvas.width = Math.floor(viewport.width * ratio);
        canvas.height = Math.floor(viewport.height * ratio);
        canvas.style.width = `${Math.floor(viewport.width)}px`;
        canvas.style.height = `${Math.floor(viewport.height)}px`;
        pageBox.style.width = `${Math.floor(viewport.width)}px`;
        pageBox.style.height = `${Math.floor(viewport.height)}px`;
        pageBox.style.setProperty('--scale-factor', String(scale));

        state.renderTask = page.render({
            canvasContext: canvas.getContext('2d'),
            viewport,
            transform: ratio === 1 ? null : [ratio, 0, 0, ratio, 0, 0],
        });
        textBox.replaceChildren();
        state.textLayer = new pdfjs.TextLayer({ textContentSource: page.streamTextContent(), container: textBox, viewport });

        try {
            await Promise.all([state.renderTask.promise, state.textLayer.render()]);
        } catch (error) {
            if (error?.name === 'RenderingCancelledException' || error?.name === 'AbortException') return;
            throw error;
        }

        el('pdf-page-label').textContent = `${state.page} / ${state.pdf.numPages}`;
        const name = select.options[select.selectedIndex]?.text ?? '';

        if (!state.excerpt) {
            say(`${name}, página ${state.page}.`);
            return;
        }
        const found = highlight(state.excerpt);
        if (found === 'sem-texto') {
            say(`Página ${state.page}: documento sem texto (digitalizado). Localize o trecho na imagem.`);
        } else if (found) {
            say(`Página ${state.page}: trecho destacado.`);
            scroller.scrollTo({ top: Math.max(0, found.offsetTop - 80), behavior: 'smooth' });
        } else {
            say(`Página ${state.page}: trecho não localizado no texto da página; confira visualmente.`);
        }
    }

    async function show(docId, page, excerpt) {
        try {
            if (docId !== state.docId) {
                say('Abrindo o documento…');
                const pdf = await load(docId);
                if (!pdf) {
                    say('O documento desta evidência não está disponível para visualização.');
                    return;
                }
                state.pdf = pdf;
                state.docId = docId;
                select.value = docId;
            }
            state.page = Math.min(Math.max(1, page || 1), state.pdf.numPages);
            state.excerpt = excerpt || null;
            scroller.scrollTo({ top: 0 });
            await render();
            if (!page && excerpt) say(`Sem página indicada pela IA: mostrando a página ${state.page}.`);
        } catch (error) {
            console.error(error);
            say('Não foi possível abrir o PDF neste navegador. Use o link do documento para baixá-lo.');
        }
    }

    select.addEventListener('change', () => show(select.value, 1, null));
    el('pdf-prev').addEventListener('click', () => state.page > 1 && show(state.docId, state.page - 1, null));
    el('pdf-next').addEventListener('click', () => state.pdf && state.page < state.pdf.numPages && show(state.docId, state.page + 1, null));
    el('pdf-zoom-in').addEventListener('click', () => { state.zoom = Math.min(3, state.zoom + 0.25); render(); });
    el('pdf-zoom-out').addEventListener('click', () => { state.zoom = Math.max(0.5, state.zoom - 0.25); render(); });

    let resizeTimer;
    window.addEventListener('resize', () => { clearTimeout(resizeTimer); resizeTimer = setTimeout(render, 200); });

    document.querySelectorAll('.review-field').forEach((field) => {
        field.querySelector('summary').addEventListener('click', () => {
            document.querySelectorAll('.review-field.current').forEach((f) => f.classList.remove('current'));
            field.classList.add('current');
            if (!field.dataset.page && !field.dataset.excerpt) {
                say(`${field.dataset.label}: valor sem trecho no documento (origem: ${field.dataset.source}).`);
                return;
            }
            const docId = field.dataset.document || select.value;
            show(docId, Number(field.dataset.page) || null, field.dataset.excerpt || null);
        });
    });

    // Opens on the field in the URL (#campo-…) or on the first document.
    const target = location.hash.startsWith('#campo-') ? document.querySelector(location.hash) : null;
    if (target?.dataset.document) {
        target.classList.add('current');
        show(target.dataset.document, Number(target.dataset.page) || null, target.dataset.excerpt || null);
    } else {
        show(select.value, 1, null);
    }
}
