# Backup e recuperação

A exportação CSV/JSON não é backup integral. Ela não inclui usuários, configurações, notificações ou todos os metadados necessários para restaurar uma instalação.

## Preparação

Faça backup antes de atualizar. Pause web, scheduler e queue para ensaios de migração; não modifique a base original. Guarde arquivos em destino privado, preferencialmente criptografado, com acesso restrito. Salve a APP_KEY existente, senha do banco e configurações da implantação separadamente e com proteção equivalente. Não regenere a chave de uma instalação existente; não versionar backups nem .env. Verifique o caminho e a instância corretos antes de executar.

## SQLite

Requer Python 3. A cópia usa a API de backup consistente do SQLite (inclui transações já confirmadas no WAL), valida integridade e chaves estrangeiras e recusa sobrescrever arquivos existentes. Use diretórios privados e confiáveis; as permissões POSIX não substituem as ACLs do Windows.

```sh
umask 077
python3 scripts/sqlite_snapshot.py /actual/db.sqlite /private/new-backup.sqlite
python3 scripts/sqlite_snapshot.py /private/new-backup.sqlite /isolated/new-restored.sqlite
sha256sum /private/new-backup.sqlite > /private/new-backup.sqlite.sha256
```

Verifique o checksum protegido separadamente, contagens e somas de pagamentos em centavos; em uma instalação isolada com DB_DATABASE apontando exclusivamente para a cópia restaurada, confirme `php artisan migrate:status` e ensaie migrações, login e leitura. Mantenha scheduler/queue parados e a aplicação isolada. Nunca use `migrate:fresh` em uma base existente. Só altere a configuração para a cópia após checagem explícita do operador. Guarde a original intacta.

## PostgreSQL no Compose

Este procedimento pressupõe o Compose local fornecido, banco bills e usuário bills. O job `postgres-recovery` da CI ensaia dump, checksum, restauração transacional e leitura da aplicação em dois serviços PostgreSQL 17 independentes, com dados exclusivamente sintéticos. O Compose completo e as configurações/volumes da implantação real ainda exigem ensaio isolado do operador, antes de qualquer migração ou cutover. Use projeto de recuperação distinto, destino privado e novo; confirme os nomes sem adivinhar. Primeiro pare os processos que escrevem.

```sh
docker compose stop web scheduler queue
umask 077
backup="/PRIVATE/vencilo-$(date +%Y%m%d-%H%M%S).dump"
# Configure /PRIVATE como diretório real, privado e exclusivo.
(set -C; docker compose exec -T database pg_dump -U bills -d bills --format=custom --no-owner --no-acl > "$backup") &&
docker compose exec -T database pg_restore --list < "$backup" >/dev/null &&
sha256sum "$backup" > "$backup.sha256"
```

Se algum comando falhar, não considere o arquivo um backup; investigue sem apagar a base. Após validação e se não houver migração em andamento, retome a instância original com `docker compose start web scheduler queue`.

Restaure somente em um projeto novo e isolado. Verifique primeiro que a infraestrutura e volumes desse projeto não existiam; não inicialize web/scheduler/queue.

```sh
recovery="vencilo-restore-$(date +%s)"
docker compose -p "$recovery" up -d database
# Aguarde o banco ficar saudável (docker compose -p "$recovery" ps).
sha256sum -c "$backup.sha256" &&
docker compose -p "$recovery" exec -T database pg_restore -U bills -d bills --no-owner --no-acl --single-transaction --exit-on-error < "$backup"
docker compose -p "$recovery" run --rm --no-deps web php artisan migrate:status
```

Compare contagens das tabelas users, subscriptions, billing_occurrences, billing_history, subscription_price_history, notifications e reviewed_imports, e soma de paid_amount_cents dos pagamentos confirmados. Verifique migrações, acesso autorizado e isolamento entre contas, sem enviar notificações reais. Ensaie a atualização contra a recuperação antes da original. Não use `--clean`, `DROP`, `down -v` nem substitua volumes originais. Só faça migração/cutover depois que a recuperação for validada e aprovada pelo operador.
