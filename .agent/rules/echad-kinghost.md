# Regras de Arquitetura — Projeto Echad (KingHost Nativo)

1. **Idioma:** Toda a interface do usuário, documentação, validações, logs de usuário e mensagens de erro da API devem ser escritos em **Português (Brasil / PT-BR)**.
2. **Compatibilidade KingHost (Zero Custo Extra):**
   - Nenhum recurso em produção pode depender de processos Node.js persistentes, SSR Node ou WebSockets.
   - O frontend (`frontend/`) deve gerar arquivos estáticos puros (`dist/`) via `npm run build` com `base: './'` no `vite.config.ts`, servidos diretamente pelo Apache/Nginx da KingHost.
   - Toda regra de servidor, API REST, upload em `/storage` e rotinas agendadas (Cron) deve ser escrita em **PHP 8.2+** compatível com **Apache (`.htaccess`)** e **MySQL/MariaDB** nativos da KingHost.
   - Atualizações de quadros/tarefas em quase tempo real devem usar *Smart Polling* HTTP.
3. **Segurança e Controle de Acesso:**
   - Todas as consultas SQL em PHP devem utilizar **PDO com Prepared Statements** (proibido interpolar variáveis em strings SQL).
   - A autenticação deve usar JWT e todo endpoint protegido deve validar perfil (`access_level`) e departamento (`RBAC`) via middleware antes de acessar ou modificar dados.
   - Arquivos em `/storage` não devem ficar expostos diretamente na web; o acesso deve ser intermediado por PHP após validação de autenticação/autorização.
