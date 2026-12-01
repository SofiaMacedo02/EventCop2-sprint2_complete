/* Galeria de eventos EventCop: pesquisa em tempo real, filtros combinados e favoritos em localStorage. */
(function () {
    'use strict';

    // Evita inicialização duplicada caso o script seja incluído duas vezes
    if (window.__eventcopGaleriaInit) return;
    window.__eventcopGaleriaInit = true;

    const STORAGE_KEY = 'eventcop_favoritos_v1';

    function lerFavoritos() {
        try {
            const bruto = localStorage.getItem(STORAGE_KEY);
            if (!bruto) return [];
            const lista = JSON.parse(bruto);
            if (!Array.isArray(lista)) return [];
            return lista
                .map((item) => Number(item))
                .filter((id) => Number.isFinite(id) && id > 0);
        } catch (e) {
            return [];
        }
    }

    function salvarFavoritos(setIds) {
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(Array.from(setIds)));
        } catch (e) {
            // Falha silenciosa se o navegador bloquear storage
        }
    }

    function normalizar(texto) {
        return String(texto || '')
            .toLowerCase()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .trim();
    }

    function iniciarGaleria() {
        const gridTodos = document.getElementById('gridTodos');
        if (!gridTodos) return;

        const cardsPrincipais = Array.from(gridTodos.querySelectorAll('[data-ev-card]'));

        // Elementos da toolbar
        const inputBusca = document.getElementById('galSearchInput');
        const btnLimparBusca = document.getElementById('galSearchClear');
        const selFormato = document.getElementById('galFilterFormato');
        const selTipo = document.getElementById('galFilterTipo');
        const selCidade = document.getElementById('galFilterCidade');
        const btnFiltroFav = document.getElementById('galFilterFavBtn');
        const badgeFavCount = document.getElementById('galFavCount');
        const tabsCategoria = Array.from(document.querySelectorAll('[data-cat-chip]'));
        const activeTagsWrap = document.getElementById('galActiveTags');
        const btnResetAll = document.getElementById('galResetAll');
        const btnEmptyReset = document.getElementById('galEmptyReset');

        // Seções e contadores
        const summaryEl = document.getElementById('galResultSummary');
        const secTodosTitulo = document.getElementById('secTodosTitulo');
        const secTodosSub = document.getElementById('secTodosSub');
        const emptyFiltered = document.getElementById('galEmptyFiltered');
        const secTrilhas = document.getElementById('secTrilhasCategoria');
        const secFavoritos = document.getElementById('secFavoritos');
        const gridFavoritos = document.getElementById('gridFavoritos');

        const idsExistentes = new Set(
            cardsPrincipais.map((card) => Number(card.getAttribute('data-ev-id')))
        );

        const estado = {
            busca: inputBusca ? inputBusca.value : '',
            categoria: '',
            formato: selFormato ? selFormato.value : '',
            tipo: selTipo ? selTipo.value : '',
            cidade: selCidade ? selCidade.value : '',
            somenteFavoritos: false,
            favoritos: new Set(lerFavoritos()),
        };

        function temAlgumFiltroAtivo() {
            return (
                normalizar(estado.busca) !== '' ||
                estado.categoria !== '' ||
                estado.formato !== '' ||
                estado.tipo !== '' ||
                estado.cidade !== '' ||
                estado.somenteFavoritos
            );
        }

        function atualizarFavoritosUI() {
            // Conta apenas favoritos que existem na galeria atual
            let totalValidos = 0;
            estado.favoritos.forEach((id) => {
                if (idsExistentes.has(id)) totalValidos++;
            });

            if (badgeFavCount) {
                badgeFavCount.textContent = String(totalValidos);
            }

            if (btnFiltroFav) {
                btnFiltroFav.classList.toggle('is-active', estado.somenteFavoritos);
                btnFiltroFav.setAttribute('aria-pressed', estado.somenteFavoritos ? 'true' : 'false');
            }

            // Atualiza todos os botões de favorito na página (hero, catálogo e trilhas)
            document.querySelectorAll('[data-fav-toggle]').forEach((btn) => {
                const id = Number(btn.getAttribute('data-fav-toggle'));
                const estaSalvo = estado.favoritos.has(id);
                btn.classList.toggle('is-favorited', estaSalvo);
                btn.setAttribute('aria-pressed', estaSalvo ? 'true' : 'false');

                const label = btn.querySelector('[data-fav-label]');
                if (label) {
                    label.textContent = estaSalvo ? 'Salvo nos favoritos' : 'Salvar nos favoritos';
                }
            });

            // Atualiza a vitrine "Seus favoritos" quando não há filtros ativos
            if (secFavoritos && gridFavoritos) {
                gridFavoritos.innerHTML = '';
                const cardsFavoritados = cardsPrincipais.filter((card) =>
                    estado.favoritos.has(Number(card.getAttribute('data-ev-id')))
                );

                if (cardsFavoritados.length > 0 && !temAlgumFiltroAtivo()) {
                    cardsFavoritados.forEach((card) => {
                        const clone = card.cloneNode(true);
                        clone.hidden = false;
                        clone.removeAttribute('data-ev-card'); // evita duplicar na contagem do grid principal
                        gridFavoritos.appendChild(clone);
                    });
                    secFavoritos.hidden = false;
                } else {
                    secFavoritos.hidden = true;
                }
            }
        }

        function alternarFavorito(id) {
            if (!Number.isFinite(id) || id <= 0) return;

            if (estado.favoritos.has(id)) {
                estado.favoritos.delete(id);
            } else {
                estado.favoritos.add(id);
            }

            salvarFavoritos(estado.favoritos);
            aplicarFiltros();
        }

        function renderizarTagsAtivas() {
            if (!activeTagsWrap) return;
            activeTagsWrap.innerHTML = '';

            const tags = [];

            if (estado.busca.trim() !== '') {
                tags.push({ key: 'busca', label: 'Busca: "' + estado.busca.trim() + '"' });
            }
            if (estado.categoria !== '') {
                const tab = tabsCategoria.find((t) => (t.getAttribute('data-cat-chip') || '') === estado.categoria);
                if (tab) {
                    tags.push({ key: 'categoria', label: 'Categoria: ' + tab.textContent.trim() });
                }
            }
            if (estado.formato !== '' && selFormato) {
                const txt = selFormato.options[selFormato.selectedIndex]?.text || estado.formato;
                tags.push({ key: 'formato', label: 'Modalidade: ' + txt });
            }
            if (estado.tipo !== '' && selTipo) {
                const txt = selTipo.options[selTipo.selectedIndex]?.text || estado.tipo;
                tags.push({ key: 'tipo', label: 'Tipo: ' + txt });
            }
            if (estado.cidade !== '' && selCidade) {
                const txt = selCidade.options[selCidade.selectedIndex]?.text || estado.cidade;
                tags.push({ key: 'cidade', label: 'Cidade: ' + txt });
            }
            if (estado.somenteFavoritos) {
                tags.push({ key: 'favoritos', label: 'Somente favoritos' });
            }

            if (tags.length === 0) {
                activeTagsWrap.hidden = true;
                return;
            }

            tags.forEach((item) => {
                const span = document.createElement('span');
                span.className = 'stream-active-tag';
                span.textContent = item.label;

                const btn = document.createElement('button');
                btn.type = 'button';
                btn.setAttribute('aria-label', 'Remover ' + item.label);
                btn.textContent = '×';
                btn.addEventListener('click', () => removerFiltro(item.key));

                span.appendChild(btn);
                activeTagsWrap.appendChild(span);
            });

            activeTagsWrap.hidden = false;
        }

        function removerFiltro(key) {
            if (key === 'busca') {
                estado.busca = '';
                if (inputBusca) inputBusca.value = '';
            } else if (key === 'categoria') {
                estado.categoria = '';
                tabsCategoria.forEach((t) =>
                    t.classList.toggle('is-active', (t.getAttribute('data-cat-chip') || '') === '')
                );
            } else if (key === 'formato') {
                estado.formato = '';
                if (selFormato) selFormato.value = '';
            } else if (key === 'tipo') {
                estado.tipo = '';
                if (selTipo) selTipo.value = '';
            } else if (key === 'cidade') {
                estado.cidade = '';
                if (selCidade) selCidade.value = '';
            } else if (key === 'favoritos') {
                estado.somenteFavoritos = false;
            }
            aplicarFiltros();
        }

        function aplicarFiltros() {
            const termo = normalizar(estado.busca);
            let totalVisiveis = 0;

            if (selFormato) selFormato.classList.toggle('has-value', estado.formato !== '');
            if (selTipo) selTipo.classList.toggle('has-value', estado.tipo !== '');
            if (selCidade) selCidade.classList.toggle('has-value', estado.cidade !== '');

            cardsPrincipais.forEach((card) => {
                const id = Number(card.getAttribute('data-ev-id'));
                const textoCard = normalizar(card.getAttribute('data-ev-search') || card.textContent);
                const catCard = String(card.getAttribute('data-ev-categoria') || '');
                const fmtCard = String(card.getAttribute('data-ev-formato') || '');
                const tipoCard = String(card.getAttribute('data-ev-tipo') || '');
                const cidCard = normalizar(card.getAttribute('data-ev-cidade') || '');

                const okBusca = termo === '' || textoCard.includes(termo);
                const okCategoria = estado.categoria === '' || catCard === estado.categoria;
                const okFormato = estado.formato === '' || fmtCard === estado.formato;
                const okTipo = estado.tipo === '' || tipoCard === estado.tipo;
                const okCidade = estado.cidade === '' || cidCard === normalizar(estado.cidade);
                const okFavorito = !estado.somenteFavoritos || estado.favoritos.has(id);

                const exibir = okBusca && okCategoria && okFormato && okTipo && okCidade && okFavorito;
                card.hidden = !exibir;

                if (exibir) {
                    totalVisiveis++;
                }
            });

            const filtrado = temAlgumFiltroAtivo();

            if (btnLimparBusca) btnLimparBusca.hidden = estado.busca.trim() === '';
            if (btnResetAll) btnResetAll.hidden = !filtrado;
            if (emptyFiltered) emptyFiltered.hidden = totalVisiveis > 0;
            if (secTrilhas) secTrilhas.hidden = filtrado;

            if (summaryEl) {
                summaryEl.textContent =
                    totalVisiveis === 1
                        ? '1 evento encontrado'
                        : `${totalVisiveis} eventos encontrados`;
            }

            if (secTodosTitulo && secTodosSub) {
                if (
                    estado.somenteFavoritos &&
                    termo === '' &&
                    estado.categoria === '' &&
                    estado.formato === '' &&
                    estado.tipo === '' &&
                    estado.cidade === ''
                ) {
                    secTodosTitulo.textContent = 'Eventos favoritados';
                    secTodosSub.textContent = 'Sua lista pessoal de eventos salvos neste navegador';
                } else if (filtrado) {
                    secTodosTitulo.textContent = 'Resultados filtrados';
                    secTodosSub.textContent = 'Exibindo eventos correspondentes aos critérios selecionados';
                } else {
                    secTodosTitulo.textContent = 'Todos os eventos';
                    secTodosSub.textContent = 'Explore toda a programação publicada na plataforma';
                }
            }

            renderizarTagsAtivas();
            atualizarFavoritosUI();
        }

        function limparTodosFiltros() {
            estado.busca = '';
            estado.categoria = '';
            estado.formato = '';
            estado.tipo = '';
            estado.cidade = '';
            estado.somenteFavoritos = false;

            if (inputBusca) inputBusca.value = '';
            if (selFormato) selFormato.value = '';
            if (selTipo) selTipo.value = '';
            if (selCidade) selCidade.value = '';

            tabsCategoria.forEach((tab) => {
                tab.classList.toggle('is-active', (tab.getAttribute('data-cat-chip') || '') === '');
            });

            aplicarFiltros();
        }

        // Eventos de clique delegados (favoritar e atalho das trilhas)
        document.addEventListener('click', (e) => {
            const favBtn = e.target.closest('[data-fav-toggle]');
            if (favBtn) {
                e.preventDefault();
                e.stopPropagation();
                const id = Number(favBtn.getAttribute('data-fav-toggle'));
                alternarFavorito(id);
                return;
            }

            const catBtn = e.target.closest('[data-select-cat]');
            if (catBtn) {
                e.preventDefault();
                const cat = catBtn.getAttribute('data-select-cat') || '';
                estado.categoria = cat;
                tabsCategoria.forEach((tab) => {
                    tab.classList.toggle('is-active', (tab.getAttribute('data-cat-chip') || '') === cat);
                });
                aplicarFiltros();
                document.getElementById('secTodos')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });

        // Pesquisa em tempo real
        if (inputBusca) {
            inputBusca.addEventListener('input', () => {
                estado.busca = inputBusca.value;
                aplicarFiltros();
            });
            inputBusca.addEventListener('search', () => {
                estado.busca = inputBusca.value;
                aplicarFiltros();
            });
        }

        if (btnLimparBusca) {
            btnLimparBusca.addEventListener('click', () => {
                estado.busca = '';
                if (inputBusca) {
                    inputBusca.value = '';
                    inputBusca.focus();
                }
                aplicarFiltros();
            });
        }

        // Selects combinados
        if (selFormato) {
            selFormato.addEventListener('change', () => {
                estado.formato = selFormato.value;
                aplicarFiltros();
            });
        }

        if (selTipo) {
            selTipo.addEventListener('change', () => {
                estado.tipo = selTipo.value;
                aplicarFiltros();
            });
        }

        if (selCidade) {
            selCidade.addEventListener('change', () => {
                estado.cidade = selCidade.value;
                aplicarFiltros();
            });
        }

        // Botão de filtro "Meus favoritos"
        if (btnFiltroFav) {
            btnFiltroFav.addEventListener('click', () => {
                estado.somenteFavoritos = !estado.somenteFavoritos;
                aplicarFiltros();
            });
        }

        // Abas de categoria
        tabsCategoria.forEach((tab) => {
            tab.addEventListener('click', () => {
                estado.categoria = tab.getAttribute('data-cat-chip') || '';
                tabsCategoria.forEach((t) => t.classList.remove('is-active'));
                tab.classList.add('is-active');
                aplicarFiltros();
            });
        });

        if (btnResetAll) btnResetAll.addEventListener('click', limparTodosFiltros);
        if (btnEmptyReset) btnEmptyReset.addEventListener('click', limparTodosFiltros);

        // Estado inicial
        aplicarFiltros();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciarGaleria);
    } else {
        iniciarGaleria();
    }
})();