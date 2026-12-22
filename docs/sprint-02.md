# Sprints 02 e 03 — decisões e portabilidade privada

## Alinhamento e revisão

- Liderança: priorizou segurança e integridade do ledger, separou frentes por contrato e verificou a integração antes de publicar.
- Domínio: tipos de compromisso, datas explícitas e relatórios somente leitura; serialização da criação por proprietário para integrar com a importação.
- Scheduler: lembretes por tipo, data e antecedência; revisão do contrato com domínio e QA.
- Frontend: formulário, dashboard, relatório e revisão de extratos; confirmou os contratos de datas civis e totais com o domínio.
- Importação: servidor aceita apenas compromissos revisados, com recibo idempotente; frontend interpreta o arquivo localmente. QA revisou isolamento, limites, repetição e distinção entre previsão e pagamento.
- Revisão de integração: separação entre previsto e confirmado, períodos de relatório, replay e prevenção de colisões exatas. Nenhum pagamento, conexão bancária ou cancelamento externo ocorre.

## Resultado

- Tipos: fixo, variável, parcelado e contrato; prazos informados pelo proprietário (fim de teste, revisão de renovação e prazo de cancelamento).
- Relatório mensal e dos últimos 30/90/365 dias, atribuído ao vencimento; previsão não gerada é subconjunto, nunca valor adicional.
- CSV/OFX local, seleção desmarcada por padrão, revisão dos candidatos antes da criação; exportação do ledger em CSV/JSON.
- Validação integrada: 39 testes PHP (269 assertions), sete testes do parser, TypeScript e build.

## Encerramento P2: reversão e recuperação

- Nova revisão de domínio/QA: bloqueios na ordem dos compromissos e, depois, do proprietário; recibo revalidado dentro da transação. Reversão somente para lotes intactos sem pagamentos confirmados, com confirmação explícita; inativa, anula previsões, conserva histórico, não permite reimportação, edição ou reativação. Lotes antigos sem evidência ficam bloqueados.
- Teste integrado: 43 testes PHP, 7 testes do importador e 2 testes operacionais; build e análise de tipos. Navegador real: importação, repetição, reversão, relatório, prazos, confirmação manual e responsividade 320/390/768/1440 px.
- Recuperação SQLite testada contra cópia de base migrada de aplicação real de teste: conteúdo idêntico em 17 tabelas, comprovados 2.390 centavos pagos e recibo de reversão. O script se recusa a sobrescrever arquivos. Chaves estrangeiras e integridade validadas.

## Próximos gates

A exportação CSV/JSON é portabilidade do ledger, **não é backup integral restaurável**. Para recuperação, consulte [backup e recuperação](backup-restore.md). PostgreSQL/Compose e concorrência real ainda precisam de validação em ambiente isolado. Família, moedas adicionais e PWA dependem de pilotos e revisão de privacidade.
