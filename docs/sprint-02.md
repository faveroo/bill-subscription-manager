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

## Próximos gates

A exportação é portabilidade do ledger, **não é um backup integral restaurável**. Automatizar restauração exige formato versionado completo, análise de conflitos, autorização explícita e testes de round-trip com banco real. Desfazer um lote já confirmado só deve ser possível quando não apagar histórico financeiro; até lá, desative compromissos incorretos mantendo o histórico. Esses gates permanecem abertos, assim como validação PostgreSQL/Compose em ambiente real. Família, moedas adicionais e PWA dependem de pilotos e revisão de privacidade.
