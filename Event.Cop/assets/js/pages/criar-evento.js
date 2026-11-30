/* Criar evento: contadores, regra de cidade/UF e área de arrastar e soltar.
   As validações de verdade são feitas no servidor (criar-evento.php). */
(function () {
    'use strict';

    const TIPOS = ['image/jpeg', 'image/png', 'image/webp'];
    const MAX_BYTES = 3 * 1024 * 1024;

    function formatarTamanho(bytes) {
        return bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB';
    }

    document.addEventListener('DOMContentLoaded', () => {
        const form = document.getElementById('formCriarEvento');
        if (!form) return;

        /* Contadores de caracteres */
        form.querySelectorAll('[data-ef-count]').forEach((campo) => {
            const alvo = document.getElementById(campo.dataset.efCount);
            const atualizar = () => { if (alvo) alvo.textContent = campo.value.length; };
            campo.addEventListener('input', atualizar);
            atualizar();
        });

        /* Cidade/UF só são obrigatórias em eventos presenciais ou híbridos */
        const cidade = document.getElementById('efCidade');
        const estado = document.getElementById('efEstado');
        const dica = form.querySelector('[data-ef-local-hint]');
        const marcas = form.querySelectorAll('[data-ef-local-req]');
        function atualizarLocal() {
            const online = form.querySelector('input[name="formato"]:checked')?.value === 'online';
            if (cidade) cidade.required = !online;
            if (estado) estado.required = !online;
            marcas.forEach((m) => { m.hidden = online; });
            if (dica) dica.textContent = online ? 'Evento online: cidade e UF são opcionais.' : 'Informe quando e onde o evento acontece.';
        }
        form.querySelectorAll('input[name="formato"]').forEach((r) => r.addEventListener('change', atualizarLocal));
        atualizarLocal();

        if (estado) {
            estado.addEventListener('input', () => {hh
                estado.value = estado.value.toUpperCase().replace(/[^A-Za-z]/g, '');
            });
        }

        /* Arrastar e soltar a imagem de capa */
        const zona = form.querySelector('[data-ef-drop]');
        const input = document.getElementById('efImagem');
        if (zona && input) {
            const vazio = zona.querySelector('[data-ef-drop-empty]');
            const cheio = zona.querySelector('[data-ef-drop-filled]');
            const previa = zona.querySelector('[data-ef-preview]');
            const nome = zona.querySelector('[data-ef-file-name]');
            const tamanho = zona.querySelector('[data-ef-file-size]');
            const remover = zona.querySelector('[data-ef-remove]');
            const msg = form.querySelector('[data-ef-drop-error]');
            const campo = zona.closest('.ef-field');
            let urlAtual = null;

            function erro(texto) {
                if (msg) msg.textContent = texto;
                if (campo) campo.classList.toggle('has-error', texto !== '');
            }

            function limpar() {
                input.value = '';
                if (urlAtual) { URL.revokeObjectURL(urlAtual); urlAtual = null; }
                previa.removeAttribute('src');
                cheio.hidden = true;
                vazio.hidden = false;
            }

            function aceitar(arquivo) {
                if (!TIPOS.includes(arquivo.type)) {
                    limpar();
                    erro('Use uma imagem JPG, PNG ou WEBP.');
                    return;
                }
                if (arquivo.size > MAX_BYTES) {
                    limpar();
                    erro('A imagem tem ' + formatarTamanho(arquivo.size) + '. O limite é 2 MB.');
                    return;
                }
                const lista = new DataTransfer();
                lista.items.add(arquivo);
                input.files = lista.files;

                if (urlAtual) URL.revokeObjectURL(urlAtual);
                urlAtual = URL.createObjectURL(arquivo);
                previa.src = urlAtual;
                nome.textContent = arquivo.name;
                tamanho.textContent = formatarTamanho(arquivo.size);
                vazio.hidden = true;
                cheio.hidden = false;
                erro('');
            }

            input.addEventListener('change', () => {
                if (input.files && input.files[0]) aceitar(input.files[0]);
            });

            ['dragenter', 'dragover'].forEach((ev) => zona.addEventListener(ev, (e) => {
                e.preventDefault();
                zona.classList.add('is-drag');
            }));
            ['dragleave', 'dragend'].forEach((ev) => zona.addEventListener(ev, () => zona.classList.remove('is-drag')));
            zona.addEventListener('drop', (e) => {
                e.preventDefault();
                zona.classList.remove('is-drag');
                const arquivo = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
                if (arquivo) aceitar(arquivo);
            });

            if (remover) {
                remover.addEventListener('click', (e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    limpar();
                    erro('');
                });
            }

            // Soltar fora da área não deve abrir a imagem no navegador
            ['dragover', 'drop'].forEach((ev) => window.addEventListener(ev, (e) => {
                if (!zona.contains(e.target)) e.preventDefault();
            }));
        }

        /* Mensagens do servidor: leva o foco ao primeiro erro */
        const primeiroErro = form.querySelector('.ef-field.has-error');
        if (primeiroErro) {
            primeiroErro.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }

        /* Evita envio duplicado */
        form.addEventListener('submit', (e) => {
            if (!form.checkValidity()) {
                e.preventDefault();
                form.reportValidity();
                return;
            }
            const btn = document.getElementById('efSubmit');
            if (btn) { btn.disabled = true; btn.textContent = 'Criando...'; }
        });
    });
})();
