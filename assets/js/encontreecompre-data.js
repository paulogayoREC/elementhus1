(() => {
  /**
   * Catálogo central do Encontre e Compre (/encontreecompre).
   * Ao adicionar novos produtos aqui, eles passam automaticamente a:
   * 1. Aparecer na página /encontreecompre dentro da respectiva categoria (em ordem alfabética);
   * 2. Participar do rodízio automático a cada 1 hora na vitrine de 6 destaques da página inicial.
   */
  const categories = [
    { slug: "casa-inteligente", name: "Casa Inteligente" },
    { slug: "games", name: "Games" },
    { slug: "impressoras", name: "Impressoras" },
    { slug: "monitor", name: "Monitor" },
    { slug: "pc-gamer", name: "PC Gamer" },
    { slug: "placa-mae", name: "Placa-Mãe" }
  ];

  const products = [
    {
      id: "casa-inteligente-smart-lampada-positivo",
      categorySlug: "casa-inteligente",
      category: "Casa Inteligente",
      name: "Smart Lâmpada Wi-Fi Positivo Casa Inteligente",
      url: "https://link.amazon/B0fIYEQpU",
      image: "assets/img/encontreecompre/smart-lampada-wifi-positivo.avif",
      imageAlt: "Smart Lâmpada Wi-Fi Positivo Casa Inteligente"
    },
    {
      id: "games-controle-dualsense-chroma-teal",
      categorySlug: "games",
      category: "Games",
      name: "Controle sem fio PlayStation DualSense™ – Chroma Teal",
      url: "https://link.amazon/B0gaBdpyY",
      image: "assets/img/encontreecompre/controle-dualsense-chroma-teal.avif",
      imageAlt: "Controle sem fio PlayStation DualSense Chroma Teal"
    },
    {
      id: "impressoras-hp-deskjet-multifuncional",
      categorySlug: "impressoras",
      category: "Impressoras",
      name: "Impressora multifuncional colorida HP DeskJet",
      url: "https://link.amazon/B01aye06W",
      image: "assets/img/encontreecompre/impressora-hp-deskjet.avif",
      imageAlt: "Impressora multifuncional colorida HP DeskJet"
    },
    {
      id: "monitor-lg-ultragear-27-ips-200hz",
      categorySlug: "monitor",
      category: "Monitor",
      name: "LG UltraGear Monitor Gamer 27\" IPS 200Hz",
      url: "https://link.amazon/B06usSyC8",
      image: "assets/img/encontreecompre/monitor-lg-ultragear-27-200hz.avif",
      imageAlt: "LG UltraGear Monitor Gamer 27 polegadas IPS 200Hz"
    },
    {
      id: "pc-gamer-ryzen-7",
      categorySlug: "pc-gamer",
      category: "PC Gamer",
      name: "PC GAMER RYZEN 7",
      url: "https://link.amazon/B06NSiDaG",
      image: "assets/img/encontreecompre/pc-gamer-ryzen-7.avif",
      imageAlt: "PC Gamer Ryzen 7"
    },
    {
      id: "placa-mae-gigabyte-b550m-aorus-elite",
      categorySlug: "placa-mae",
      category: "Placa-Mãe",
      name: "Placa Mãe Gigabyte B550M AORUS ELITE",
      url: "https://link.amazon/B0djDz1yU",
      image: "assets/img/encontreecompre/placa-mae-gigabyte-b550m-aorus-elite.avif",
      imageAlt: "Placa Mãe Gigabyte B550M AORUS ELITE"
    }
  ];

  window.EAT_SHOP_CATALOG = {
    rotationIntervalMs: 3600000,
    homeFeaturedCount: 6,
    categories,
    products
  };
})();
