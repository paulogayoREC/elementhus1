(() => {
  const catalog = window.EAT_SHOP_CATALOG;
  if (!catalog || !Array.isArray(catalog.products)) return;

  const ROTATION_MS = Number(catalog.rotationIntervalMs) || 3600000;
  const HOME_FEATURED_COUNT = Number(catalog.homeFeaturedCount) || 6;

  const normalizeSearch = (value) => String(value || "")
    .normalize("NFD")
    .replace(/[\u0300-\u036f]/g, "")
    .toLowerCase()
    .trim();

  const sortAlphabeticallyPtBr = (a, b) => String(a).localeCompare(String(b), "pt-BR", { sensitivity: "base" });

  const slugifyCategory = (name) => normalizeSearch(name)
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-+|-+$/g, "");

  const getSortedCategories = (products) => {
    const map = new Map();

    (catalog.categories || []).forEach((cat) => {
      if (!cat?.name) return;
      const slug = cat.slug || slugifyCategory(cat.name);
      map.set(slug, { slug, name: cat.name, count: 0 });
    });

    products.forEach((product) => {
      const slug = product.categorySlug || slugifyCategory(product.category);
      if (!map.has(slug)) {
        map.set(slug, { slug, name: product.category, count: 0 });
      }
      map.get(slug).count += 1;
    });

    return Array.from(map.values()).sort((a, b) => sortAlphabeticallyPtBr(a.name, b.name));
  };

  /**
   * Seleciona até `count` produtos para a vitrine da Home com rodízio determinístico a cada 1 hora.
   * - Quando há <= 6 produtos: exibe todos em ordem alfabética de categoria.
   * - Assim que houver > 6 produtos: alterna automaticamente a cada janela de 1 hora,
   *   priorizando diversidade entre categorias e rotacionando os itens de cada categoria.
   */
  const selectHourlyFeaturedProducts = (products, count = HOME_FEATURED_COUNT, nowMs = Date.now()) => {
    const validProducts = products.filter((item) => item && item.name && item.url && item.image);
    const categories = getSortedCategories(validProducts).filter((c) => c.count > 0);

    if (validProducts.length <= count) {
      return [...validProducts].sort((a, b) => {
        const catDiff = sortAlphabeticallyPtBr(a.category, b.category);
        return catDiff !== 0 ? catDiff : sortAlphabeticallyPtBr(a.name, b.name);
      });
    }

    const hourSlot = Math.floor(nowMs / ROTATION_MS);
    const grouped = new Map();

    categories.forEach((cat) => {
      grouped.set(
        cat.slug,
        validProducts.filter((item) => (item.categorySlug || slugifyCategory(item.category)) === cat.slug)
      );
    });

    const catSlugs = categories.map((c) => c.slug);
    const rotatedCatSlugs = catSlugs.length > count
      ? catSlugs.map((_, index) => catSlugs[(index + hourSlot) % catSlugs.length])
      : catSlugs;

    const selected = [];
    const selectedIds = new Set();
    let pass = 0;

    while (selected.length < count && pass < validProducts.length) {
      let addedInPass = false;

      for (const slug of rotatedCatSlugs) {
        if (selected.length >= count) break;
        const items = grouped.get(slug) || [];
        if (items.length === 0) continue;

        const pickIndex = (hourSlot + pass) % items.length;
        const candidate = items[pickIndex];
        if (candidate && !selectedIds.has(candidate.id)) {
          selected.push(candidate);
          selectedIds.add(candidate.id);
          addedInPass = true;
        }
      }

      if (!addedInPass) break;
      pass += 1;
    }

    return selected;
  };

  const createExternalArrowIcon = () => {
    const ns = "http://www.w3.org/2000/svg";
    const svg = document.createElementNS(ns, "svg");
    svg.setAttribute("viewBox", "0 0 20 20");
    svg.setAttribute("aria-hidden", "true");
    svg.setAttribute("focusable", "false");
    svg.classList.add("eec-cta-icon");

    const path = document.createElementNS(ns, "path");
    path.setAttribute("d", "M6 14 14 6M8 6h6v6");
    path.setAttribute("fill", "none");
    path.setAttribute("stroke", "currentColor");
    path.setAttribute("stroke-width", "2");
    path.setAttribute("stroke-linecap", "round");
    path.setAttribute("stroke-linejoin", "round");

    svg.appendChild(path);
    return svg;
  };

  const createProductCard = (product, options = {}) => {
    const { isHome = false, eager = false } = options;

    const article = document.createElement("article");
    article.className = isHome ? "eec-card eec-card-home" : "eec-card";
    article.dataset.productId = product.id;
    article.dataset.categorySlug = product.categorySlug || slugifyCategory(product.category);

    const media = document.createElement("div");
    media.className = "eec-card-media";

    const badge = document.createElement("span");
    badge.className = "eec-card-badge";
    badge.textContent = product.category;

    const img = document.createElement("img");
    img.src = product.image;
    img.alt = product.imageAlt || product.name;
    img.loading = eager ? "eager" : "lazy";
    img.decoding = "async";

    media.append(badge, img);

    const body = document.createElement("div");
    body.className = "eec-card-body";

    const title = document.createElement("h3");
    title.className = "eec-card-title";
    title.textContent = product.name;

    const footer = document.createElement("div");
    footer.className = "eec-card-footer";

    const link = document.createElement("a");
    link.className = "button button-primary eec-cta";
    link.href = product.url;
    link.target = "_blank";
    link.rel = "noopener noreferrer sponsored nofollow";
    link.setAttribute("aria-label", `Encontre Aqui: ${product.name}`);
    link.append(document.createTextNode("Encontre Aqui"), createExternalArrowIcon());

    footer.appendChild(link);
    body.append(title, footer);
    article.append(media, body);

    return article;
  };

  /* ========================================================================
     1. Página dedicada: Encontre e Compre (/encontreecompre)
     ======================================================================== */
  const initCatalogPage = () => {
    const sectionsHost = document.querySelector("[data-shop-sections]");
    const filterHost = document.querySelector("[data-shop-filters]");
    if (!sectionsHost || !filterHost) return;

    const searchInput = document.querySelector("[data-shop-search]");
    const countLabel = document.querySelector("[data-shop-count]");
    const clearBtn = document.querySelector("[data-shop-clear]");
    const emptyBox = document.querySelector("[data-shop-empty]");
    const resetEmptyBtn = document.querySelector("[data-shop-reset-empty]");

    const categories = getSortedCategories(catalog.products);
    const params = new URLSearchParams(window.location.search);
    const initialParam = slugifyCategory(params.get("categoria") || "");
    const hasInitialCategory = categories.some((cat) => cat.slug === initialParam);

    const filterState = {
      category: hasInitialCategory ? initialParam : "all",
      query: ""
    };

    const syncUrlParam = () => {
      if (!window.history?.replaceState) return;
      const nextUrl = new URL(window.location.href);
      if (filterState.category === "all") {
        nextUrl.searchParams.delete("categoria");
      } else {
        nextUrl.searchParams.set("categoria", filterState.category);
      }
      window.history.replaceState({}, document.title, nextUrl.pathname + nextUrl.search);
    };

    const renderFilterPills = () => {
      filterHost.textContent = "";

      const makePill = (slug, label, count) => {
        const button = document.createElement("button");
        button.type = "button";
        button.className = "eec-filter-pill";
        if (filterState.category === slug) {
          button.classList.add("is-active");
          button.setAttribute("aria-pressed", "true");
        } else {
          button.setAttribute("aria-pressed", "false");
        }
        button.dataset.filterCategory = slug;

        const textSpan = document.createElement("span");
        textSpan.textContent = label;
        const countSpan = document.createElement("small");
        countSpan.textContent = String(count);

        button.append(textSpan, countSpan);
        button.addEventListener("click", () => {
          filterState.category = slug;
          syncUrlParam();
          renderCatalog();
        });
        return button;
      };

      filterHost.appendChild(makePill("all", "Todas as categorias", catalog.products.length));
      categories.forEach((cat) => {
        filterHost.appendChild(makePill(cat.slug, cat.name, cat.count));
      });
    };

    const renderCatalog = () => {
      renderFilterPills();
      sectionsHost.textContent = "";

      const normalizedQuery = normalizeSearch(filterState.query);
      const activeCategories = filterState.category === "all"
        ? categories
        : categories.filter((cat) => cat.slug === filterState.category);

      let totalVisible = 0;

      activeCategories.forEach((cat) => {
        const items = catalog.products
          .filter((item) => (item.categorySlug || slugifyCategory(item.category)) === cat.slug)
          .filter((item) => {
            if (!normalizedQuery) return true;
            return (
              normalizeSearch(item.name).includes(normalizedQuery)
              || normalizeSearch(item.category).includes(normalizedQuery)
            );
          })
          .sort((a, b) => sortAlphabeticallyPtBr(a.name, b.name));

        if (!items.length) return;

        totalVisible += items.length;

        const group = document.createElement("section");
        group.className = "eec-category-group";
        group.id = `categoria-${cat.slug}`;
        group.setAttribute("aria-labelledby", `titulo-${cat.slug}`);

        const heading = document.createElement("div");
        heading.className = "eec-category-header";

        const titleWrap = document.createElement("div");
        const kicker = document.createElement("p");
        kicker.className = "eec-category-kicker";
        kicker.textContent = "Categoria";
        const h2 = document.createElement("h2");
        h2.id = `titulo-${cat.slug}`;
        h2.textContent = cat.name;
        titleWrap.append(kicker, h2);

        const counter = document.createElement("span");
        counter.className = "eec-category-count";
        counter.textContent = items.length === 1 ? "1 produto" : `${items.length} produtos`;

        heading.append(titleWrap, counter);

        const grid = document.createElement("div");
        grid.className = "eec-grid";
        items.forEach((product, idx) => {
          grid.appendChild(createProductCard(product, { eager: totalVisible <= 6 && idx < 3 }));
        });

        group.append(heading, grid);
        sectionsHost.appendChild(group);
      });

      if (countLabel) {
        countLabel.textContent = totalVisible === 1
          ? "Exibindo 1 produto selecionado"
          : `Exibindo ${totalVisible} produtos selecionados`;
      }

      const hasActiveFilter = filterState.category !== "all" || normalizedQuery !== "";
      if (clearBtn) clearBtn.hidden = !hasActiveFilter;
      if (emptyBox) emptyBox.hidden = totalVisible > 0;
    };

    const resetFilters = () => {
      filterState.category = "all";
      filterState.query = "";
      if (searchInput) searchInput.value = "";
      syncUrlParam();
      renderCatalog();
    };

    searchInput?.addEventListener("input", () => {
      filterState.query = searchInput.value;
      renderCatalog();
    });

    clearBtn?.addEventListener("click", resetFilters);
    resetEmptyBtn?.addEventListener("click", resetFilters);

    renderCatalog();
  };

  /* ========================================================================
     2. Vitrine na Página Inicial (6 destaques com rotação a cada 1 hora)
     ======================================================================== */
  const initHomeShowcase = () => {
    const grid = document.querySelector("[data-home-shop-grid]");
    if (!grid) return;

    const statusBadge = document.querySelector("[data-home-shop-rotation]");
    let rotationTimer = null;

    const renderHomeProducts = () => {
      const featured = selectHourlyFeaturedProducts(catalog.products, HOME_FEATURED_COUNT, Date.now());
      grid.textContent = "";

      featured.forEach((product) => {
        grid.appendChild(createProductCard(product, { isHome: true, eager: false }));
      });

      if (statusBadge) {
        const hasRotationPool = catalog.products.length > HOME_FEATURED_COUNT;
        statusBadge.textContent = hasRotationPool
          ? "Rotação automática ativa · atualiza a cada 1h"
          : "Vitrine dinâmica · alterna a cada 1h com novos produtos";
      }

      window.clearTimeout(rotationTimer);
      const msUntilNextHour = ROTATION_MS - (Date.now() % ROTATION_MS) + 250;
      rotationTimer = window.setTimeout(renderHomeProducts, msUntilNextHour);
    };

    renderHomeProducts();
  };

  // Expõe função pura para testes automatizados
  window.EAT_SHOP_ENGINE = {
    getSortedCategories,
    selectHourlyFeaturedProducts
  };

  initCatalogPage();
  initHomeShowcase();
})();
