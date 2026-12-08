# PATRIMÔNIO — versão dinâmica + backend inicial

Esta entrega parte diretamente do ZIP original `patrimonio-frontend-dinamico`. O HTML, CSS, imagens e composição visual foram preservados. O formulário de candidatura e o login passaram a chamar a API PHP; os dados de autenticação e candidaturas são gravados em PostgreSQL.

## O que está funcional nesta etapa
- API PHP com conexão PostgreSQL por `DATABASE_URL`.
- Health check: `GET /api/health`.
- Candidatura: `POST /api/applications`.
- Login real com `password_hash` / `password_verify`: `POST /api/login`.
- Sessão opaca persistida no banco e cookie HttpOnly: `GET /api/me`, `POST /api/logout`.
- Listagem administrativa: `GET /api/admin/applications`.
- Decisão administrativa: `POST /api/admin/applications/{id}/decision`.
- Criação de conta convidada e matrícula sequencial após aprovação. `PM-0000` permanece reservado ao Founder.
- Esquema SQL, índice, constraints e sequência PostgreSQL.
- Seed do primeiro administrador via script CLI.

## Limitações conhecidas — leia antes de testar
Esta é uma primeira etapa funcional do backend, não a conclusão de todas as áreas do Private Office. Portfolio, gráficos, cursos, notícias, eventos, cartões e configurações ainda têm partes demonstrativas no JavaScript original e não foram migrados para persistência multiusuário. O painel visual de candidaturas também ainda precisa ser conectado à API administrativa. Não use os dados demonstrativos da interface como dados reais.

A aprovação cria um usuário com estado `invited` e membership `pending_activation`; o fluxo de convite/definição de senha ainda não foi implementado. O cartão QR ainda não é emitido nesta etapa. Não existem dados de investimento ou saldos reais integrados. Binance ainda não está ligada.

## Banco de dados
Crie um PostgreSQL gerenciado (recomendado para Vercel; por exemplo Neon ou Supabase). Execute `database/schema.sql` no banco. Configure `DATABASE_URL` como variável de ambiente no Vercel.

Para criar o primeiro administrador, configure no terminal as variáveis `DATABASE_URL`, `ADMIN_NAME`, `ADMIN_EMAIL` e `ADMIN_PASSWORD` (mínimo 14 caracteres) e execute:

```bash
php scripts/create-admin.php
```

Não cadastre um administrador diretamente pelo frontend. Não reutilize senha pessoal.

## Deploy de teste na Vercel
A configuração incluída utiliza `vercel-php@0.9.0`, um runtime PHP mantido pela comunidade. **Atenção: o repositório desse runtime foi arquivado em 29/10/2026 e não é um runtime oficial/suportado pela Vercel.** A própria documentação do runtime recomenda usar Docker/container para novos projetos. Portanto, este deploy serve para experimento e pode exigir ajustes; não é uma garantia de hospedagem PHP estável.

1. Importe o ZIP extraído em um repositório Git.
2. Na Vercel, importe o repositório sem framework preset.
3. Configure `DATABASE_URL` em Project Settings → Environment Variables.
4. Faça deploy.
5. Abra `/api/health`. Deve retornar `ok: true` e `database: connected`.
6. Crie o administrador usando o script em um ambiente com PHP e acesso ao mesmo banco.
7. Teste candidatura e login.

Se a Vercel rejeitar o runtime ou houver limitações de PHP, use a mesma API em um host PHP 8.2+ ou migre para o caminho Docker oficial da Vercel. O frontend pode continuar na Vercel e consumir uma API PHP hospedada separadamente.

## Desenvolvimento local
Requer PHP 8.2+, extensão `pdo_pgsql` e PostgreSQL.

```bash
php -S 127.0.0.1:8000
```

Abra `http://127.0.0.1:8000`. Configure `DATABASE_URL` no ambiente antes de testar a API.

## Segurança
- Senhas nunca são armazenadas em texto puro.
- Tokens de sessão são aleatórios; somente o hash é persistido.
- Cookie de sessão é HttpOnly e SameSite=Lax.
- SQL usa prepared statements.
- Não existe coleta de seed phrase, chave privada ou autorização para movimentar ativos.
- Defina HTTPS em produção e configure backups/monitoramento do PostgreSQL.
- Antes de abrir candidaturas ao público, implemente rate limit persistente, verificação de e-mail, política de privacidade/consentimento e proteção anti-spam.

## Arquivos importantes
- `index.html`, `styles.css`, imagens: frontend visual original.
- `app.js`: handlers de candidatura/login integrados à API; outras funções ainda demonstrativas.
- `api/index.php`: API PHP.
- `database/schema.sql`: banco e sequência de Membership IDs.
- `scripts/create-admin.php`: primeiro administrador.
- `vercel.json`: configuração experimental para Vercel.
