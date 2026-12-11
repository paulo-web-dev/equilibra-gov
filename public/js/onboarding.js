/* First-access tour with Driver.js: enviar documentos → conferir → analisar →
 * relatório. Steps whose element is hidden (menu closed on a phone) show as a
 * centred popover. Finishing or closing the tour is recorded on the server. */
(function () {
    const script = document.currentScript;
    const start = () => {
        if (!window.driver || !window.driver.js) return;

        const visible = (selector) => {
            const el = document.querySelector(selector);
            return el && el.offsetParent !== null && el.getBoundingClientRect().width > 0 ? el : undefined;
        };
        const step = (selector, title, description) => ({ element: selector ? visible(selector) : undefined, popover: { title, description } });

        const steps = [
            step(null, 'Bem-vindo ao Equilibra.gov', 'Em quatro passos você sabe o efeito da reforma tributária (LC 214/2025) e do fim da escala 6x1 (EC 141/2026) em cada contrato do órgão.'),
            step('#nav-upload', '1. Envie os documentos', 'Mande o PDF do contrato, com aditivos, planilha de custos e BDI se tiver. Arquivos enviados juntos formam um único rascunho; a IA lê tudo em segundo plano.'),
            step('#nav-contracts', '2. Confira o que a IA extraiu', 'Cada campo vem com o trecho e a página do documento, lado a lado com o PDF. Corrija o que estiver errado: a origem e cada alteração ficam registradas.'),
            step('#kpis', '3. Analise', 'Ao marcar o contrato como conferido, o motor calcula a carga tributária efetiva antes e depois (cenários Senado e TCU) e a jornada. Os totais aparecem aqui.'),
            step('#atencao', '4. Abra o relatório e siga os prazos', 'O relatório traz a recomendação (reduzir de ofício, aguardar pedido ou sem efeito), o rito, os documentos a pedir e a memória de cálculo. Aqui ficam os prazos com a contagem regressiva.'),
            step('#nav-help', 'Dúvidas?', 'Em "Como usar" está o passo a passo e o glossário (CBS, IBS, redutor, ponto de virada…). Você pode rever este tour pelo painel.'),
        ];

        let recorded = false;
        const record = () => {
            if (recorded || !script.dataset.completeUrl) return;
            recorded = true;
            const token = document.querySelector('meta[name="csrf-token"]');
            fetch(script.dataset.completeUrl, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': token ? token.content : '', 'Accept': 'application/json' },
                credentials: 'same-origin',
            }).catch(() => {});
        };

        const tour = window.driver.js.driver({
            steps,
            showProgress: true,
            progressText: '{{current}} de {{total}}',
            nextBtnText: 'Próximo',
            prevBtnText: 'Voltar',
            doneBtnText: 'Começar',
            popoverClass: 'eq-tour',
            overlayOpacity: 0.55,
            stagePadding: 6,
            stageRadius: 14,
            onDestroyed: record,
        });
        tour.drive();
    };

    if (document.readyState === 'complete') start();
    else window.addEventListener('load', start);
})();
