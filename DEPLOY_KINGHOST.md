# Guia Definitivo de Publicação — Projeto Echad (KingHost)

Este guia descreve o passo a passo completo para publicar o **Projeto Echad** na hospedagem **KingHost** (Apache + PHP 8.4 + MariaDB 11.8, sem Node.js em produção).

---

## 1. Banco de Dados MariaDB 11.8

1. No painel da **KingHost**, acesse **Gerenciar Bancos de Dados** e crie um banco **MariaDB 11.8** (ex.: `echad_prod`).
2. Crie um usuário dedicado para a aplicação (ex.: `echad_app`) com senha forte e permissões restritas em runtime:
   - `SELECT`, `INSERT`, `UPDATE`, `DELETE`
   - *(Opcional: libere `CREATE`, `ALTER`, `INDEX` apenas durante a importação inicial e revogue depois).*

---

## 2. Ordem Exata de Importação no phpMyAdmin

Acesse o **phpMyAdmin** pelo painel da KingHost, selecione o banco `echad_prod` e importe os arquivos da pasta `_database_deploy/` **exatamente nesta ordem**:

1. `schema.sql`
2. `seed.sql`
3. `migrations/0002_hr_finance_enhancements.sql`
4. `migrations/0003_it_pillar_foundation_and_vault.sql`
5. `migrations/0004_it_assets_inventory.sql`
6. `migrations/0005_it_contracts_and_recurrences.sql`
7. `migrations/0006_it_billing_automation.sql`
8. `migrations/0007_it_helpdesk_core.sql`
9. `migrations/0008_hr_engagement_and_comms.sql`
10. `migrations/0009_hr_hierarchical_feedbacks.sql`
11. `migrations/0010_hr_flexible_goals_and_analytics.sql`

> **Importante:** Nunca envie a pasta `_database_deploy/` para o diretório público `www/` do servidor.

---

## 3. Configuração do PHP 8.4 na KingHost

1. No painel da KingHost, acesse **Configurar PHP** e selecione a versão **PHP 8.4**.
2. Confirme se as seguintes extensões estão habilitadas:
   - `pdo_mysql`
   - `sodium` *(obrigatória para o Cofre de Credenciais)*
   - `mbstring`
   - `openssl`
   - `imap` *(obrigatória para captura automática de boletos/XML por e-mail)*
   - `xml` *(obrigatória para parser de NFe/NFSe)*
   - `fileinfo` *(obrigatória para validação real de MIME type em uploads)*

---

## 4. Chaves de Segurança, `.env` e Upload SFTP

1. Gere uma `VAULT_MASTER_KEY` segura de 256 bits executando no servidor (ou localmente com PHP CLI):
   ```bash
   php api/bin/generate_vault_key.php
   ```
2. Gere também um `JWT_SECRET` forte (64 caracteres aleatórios).
3. Na pasta `/release/api/`, copie `.env.example` para `.env` e preencha:
   - `APP_ENV=production`
   - `DB_HOST`, `DB_PORT=3306`, `DB_NAME`, `DB_USER`, `DB_PASS`
   - `JWT_SECRET` e `VAULT_MASTER_KEY`
   - `CORS_ALLOWED_ORIGIN=https://seu-dominio.com.br`
   - Credenciais IMAP (`IT_BILLING_IMAP_*`) para a caixa de faturamento de TI.
4. Via **SFTP**, envie todo o conteúdo de `/release/` (**exceto** `_database_deploy/`) para a pasta `www/` da KingHost.
5. Teste a saúde da API acessando:
   `https://seu-dominio.com.br/api/health`

---

## 5. Configuração dos Cron Jobs no Painel KingHost

No painel da KingHost, acesse **Tarefas Agendadas (Cron)** e cadastre os dois jobs abaixo (substituindo `SEU_USUARIO` pelo usuário da sua hospedagem):

1. **Rotina Diária (07:00) — Contratos e Alertas:**
   - Expressão: `0 7 * * *`
   - Comando:
     ```bash
     php -q /home/SEU_USUARIO/www/api/bin/cron_daily.php
     ```

2. **Captura de Cobranças TI (a cada 30 minutos) — Boletos, XML e NFSe:**
   - Expressão: `*/30 * * * *`
   - Comando:
     ```bash
     php -q /home/SEU_USUARIO/www/api/bin/cron_it_billing.php
     ```

3. **Automações de RH (a cada 15 minutos) — Comunicados, Aniversariantes e Notificações:**
   - Expressão: `*/15 * * * *`
   - Comando:
     ```bash
     php -q /home/SEU_USUARIO/www/api/bin/cron_hr_automations.php
     ```

---

## 6. Testes de Fumaça (Smoke Tests Pós-Deploy)

1. **Saúde da API & Banco:** acessar `https://seu-dominio.com.br/api/health` e confirmar `"connected": true`.
2. **Login & Busca Global (`Ctrl+K`):** autenticar no frontend, pressionar `Ctrl+K` e buscar por um item.
3. **Planejamento:** criar uma tarefa rápida e mover no Kanban.
4. **Docs & Canvas:** criar um documento e testar o auto-save.
5. **Financeiro:** verificar o painel Orçado vs. Realizado.
6. **Tecnologia (TI) & Chamados:** abrir o Cofre de Senhas, cadastrar um ativo no Inventário e abrir um chamado de teste.
7. **RH Engajamento:** publicar um comunicado, testar o envio de feedback hierárquico e criar uma meta em Metas & OKRs.
