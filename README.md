# Vencilo

**Antecipe suas contas.** Um planejador de compromissos financeiros recorrentes com foco em privacidade, desenvolvido em Laravel, Inertia, React e TypeScript.

O Vencilo ajuda a distinguir o que está previsto, vencido sem confirmação e efetivamente registrado pelo usuário. Ele não consulta contas bancárias, efetua pagamentos nem cancela serviços externos.

## Recursos

- Cadastro rápido de compromissos recorrentes e parcelas finitas.
- Agenda, painel de vencimentos e confirmação manual do valor realmente pago.
- Histórico de preços e cobranças: registros antigos automáticos permanecem identificados como não verificados.
- Tipos de compromisso, prazos de decisão e lembretes internos opcionais com fuso horário por conta.
- Relatórios de estimativas e pagamentos confirmados; importação CSV/OFX revisada localmente, reversão segura de lotes intactos e exportação CSV/JSON.
- Interface responsiva em português, com identidade visual documentada em [DESIGN.md](DESIGN.md).

## Executar localmente

Requisitos: PHP 8.4.1+, Composer 2, Node 24 LTS e npm 11+.

```bash
git clone https://github.com/faveroo/vencilo.git
cd vencilo
composer install
npm ci
cp .env.example .env
php artisan key:generate
php -r "file_exists('database/database.sqlite') || touch('database/database.sqlite');"
php artisan migrate --seed
php artisan wayfinder:generate --with-form
composer run dev
```

Para lembretes locais, execute também `php artisan schedule:work`. Consulte [scheduler e Compose](docs/scheduler.md) para processos separados, configuração privada e cuidados de backup. Não publique o servidor de desenvolvimento na internet.

## Validar

```bash
npm run types:check
npm run build
php artisan test
composer audit --locked
npm audit
```

## Documentação

- [Ledger e compatibilidade de histórico](BILLING_LEDGER.md)
- [Roadmap](docs/roadmap.md)
- [Sprint 01](docs/sprint-01.md) · [Sprints 02/03](docs/sprint-02.md)
- [Importação e exportação privadas](docs/import.md) · [Backup e recuperação](docs/backup-restore.md)
- [Regras de engenharia](AGENTS.md)

Segurança, correção e dados privados antes de conveniência. Não forneça senhas bancárias ou números completos de cartões.

Projeto anteriormente chamado Bill Subscription Manager. Histórico e autoria preservados.
