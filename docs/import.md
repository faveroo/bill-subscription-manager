# Importação e exportação privadas

A leitura ocorre no navegador (HTTPS ou localhost). O extrato original e metadados bancários não são enviados. O proprietário decide quais compromissos cadastrar e revisa nome, valor, ciclo e vencimento estimado. Nenhuma despesa do extrato vira pagamento confirmado.

CSV UTF-8: colunas `data;descrição;valor` (ou `date,merchant,amount`). Datas DD/MM/AAAA ou AAAA-MM-DD. Escolha o sinal que representa despesas. OFX: subconjunto UTF-8 de um único extrato BANKTRANLIST/STMTTRN com DTPOSTED, TRNAMT e NAME; débitos negativos. Sem DTD, entidades externas ou múltiplos extratos. Limites: 1 MiB, 1.000 transações, 100 candidatos confirmados por lote.

Sugestões de recorrência são heurísticas por nome normalizado, valor exato e intervalo. Valores variáveis, nomes diferentes, intervalos irregulares e duplicatas podem exigir revisão manual. Nenhuma sugestão é selecionada automaticamente. Remova dados pessoais do nome; o nome revisado e demais campos selecionados serão guardados pelo servidor.

Lotes com conteúdo exatamente igual, inclusive reordenados, retornam o recibo existente; alterações podem produzir nova identidade. Colisões exatas com compromissos existentes rejeitam todo o lote. Não há deduplicação aproximada nem mescla automática. Se houver interrupção de conexão, repita o mesmo lote para evitar duplicação. Não envie extratos novos para tentar resolver uma confirmação incerta.

Exportação autenticada: CSV/JSON das definições e ocorrências armazenadas, distinguindo pagamentos confirmados, previsões e eventos legados não verificados; sem credenciais ou extrato. Até 10.000 registros, sem truncamento silencioso. Arquivos exportados contêm dados financeiros: guarde-os em local seguro.

Não há restauração por importação do arquivo de exportação, nem reversão destrutiva de histórico. Para backup integral, proteja o banco e as configurações conforme [scheduler e Compose](scheduler.md) e valide uma restauração isolada antes de depender dela.
