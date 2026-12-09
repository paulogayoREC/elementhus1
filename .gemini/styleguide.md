# Guia de Estilo e Idioma — Gemini Code Assist

## Idioma obrigatório
- Responda, revise código, escreva comentários de Pull Request, resumos e sugestões **estritamente em Português do Brasil (pt-BR)**.
- Utilize sempre a ortografia oficial da língua portuguesa do Brasil com acentuação completa em UTF-8 (compatível com o padrão brasileiro ABNT2: `ç`, `ã`, `õ`, `á`, `é`, `í`, `ó`, `ú`, `â`, `ê`, `ô`, `à`). Não omita acentos em textos voltados ao usuário ou em explicações.
- Termos técnicos amplamente consolidados (como `commit`, `branch`, `pull request`, `endpoint`, `CSRF`, `PDO`, `rate limit`, `slug`) podem ser mantidos em inglês quando tornarem a explicação mais clara, mantendo toda a redação em Português do Brasil.

## Diretrizes do projeto (`encontreaquitech.com`)
- Respeite rigorosamente as regras de arquitetura, segurança, conteúdo editorial e fluxo Git definidas em `AGENTS.md` e `docs/ai-map.md`.
- Em revisões de código, priorize segurança (prepared statements, CSRF, rate limit, sanitização e não exposição de segredos ou dados sensíveis), clareza e compatibilidade com HTML/CSS/JS vanilla e PHP procedural.
