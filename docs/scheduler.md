# Operação das cobranças previstas

O comando `app:update-next-billing` gera uma janela de 90 dias no fuso civil de cada usuário de ocorrências previstas. Não muda uma ocorrência para paga. `subscriptions:check-expiring` consulta ocorrências não confirmadas e datas de decisão (fim do teste, revisão de renovação e prazo de cancelamento) de compromissos ativos. As datas de decisão são opcionais, informadas pelo usuário, não recorrentes e nunca renovam nem cancelam contratos. Por padrão, lembretes estão **desativados** para cada usuário; a preferência inclui fuso horário. Os avisos desta etapa são internos, persistidos na tabela de notificações. Não há envio de e-mail, SMS ou transação bancária.

O identificador de cada aviso interno deriva de usuário, ocorrência, data e antecedência nas cobranças, ou usuário, compromisso, tipo de decisão, data e antecedência nos prazos; reprocessar a agenda não cria duplicatas. Uma data de decisão alterada pode gerar novo aviso, mas restaurar uma data anterior não duplica o aviso original. O histórico de notificações não representa o estado atual do compromisso. A confirmação de pagamento continua sendo uma ação separada. Avisos não entregues por interrupção superior a um dia não são retroativos nesta etapa; a agenda ainda mostra as pendências.

## Execução local com Compose

Em instalação nova, gere uma chave aleatória de 32 bytes (por exemplo `openssl rand -base64 32` e prefixe com `base64:`) e uma senha de banco forte. Guarde-as em um arquivo de ambiente local, fora de controle de versão, como APP_KEY e DB_PASSWORD. Nunca regenere a chave de uma instalação existente. Execute `docker compose up --build`. O banco não é exposto e a aplicação escuta somente em localhost:10000.

O serviço migrate deve terminar antes dos três processos web, scheduler e queue. Inspecione `docker compose ps` e `docker compose logs scheduler`; para conferir a agenda, execute `docker compose exec web php artisan schedule:list`. Antes de atualizar dados existentes, faça backup e ensaie restauração/migração em uma cópia isolada; não use esse Compose diretamente para produção pública (TLS, segredos, monitoramento e servidor web de produção exigem configuração própria).

Antes de atualizar uma instalação antiga, pause os processos de scheduler e queue. Inspecione os jobs antigos de notificação; estes poderiam conter canais de e-mail da implementação anterior. Não reexecute nem descarte jobs desconhecidos de forma automática. Após a migração, retome os processos apenas com a nova versão.

Em outra implantação, adicione um processo dedicado `php artisan schedule:work` (ou cron `schedule:run` por minuto) e um worker. Use cache/banco compartilhados para os locks do scheduler; não execute mais de um scheduler sem coordenação. O Dockerfile existente não inicia esses processos automaticamente.
