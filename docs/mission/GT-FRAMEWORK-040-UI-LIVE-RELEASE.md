# GT-FRAMEWORK-040 — UI Live 0.1.0 Release

## Retomada

- Feito e provado: Packagist instalou `v0.1.0`; source/dist, ZIP e 79 arquivos conferem com a tag; validate, audit, 21 testes e Chrome 1.061 asserções passaram.
- Decisões fechadas: a tag e GitHub Release existentes foram preservadas; o código segue no SHA aprovado e nenhum repositório de pacote foi usado.
- Bloqueio atual: nenhum.
- Próximo passo: commit e push do relatório e catálogo; confirmar o CI documental e encerrar a missão.

## Resultado

A release GitHub `v0.1.0` permanece inalterada e agora está instalada e homologada em consumidor Composer público. O bloqueio de cadastro registrado na tentativa inicial foi resolvido depois pelo proprietário.

## Preflight e escopo

- SHA funcional aprovado na missão 037/auditoria 038: `b8362e7d6dad84598edbaa791ed8a8ce541edc3e`.
- HEAD auditado antes da release: `78dacd9dd0c3d63ad07eaef3bfefa00e4bc5c6d8`.
- SHA final apontado pela tag de release: `19e039c42b7f067ebbb47ee1b20710058d12ffc3`.
- Não há alterações funcionais depois do SHA aprovado. O commit de release altera somente `README.md`, `CHANGELOG.md`, `SECURITY.md` e `.github/workflows/release.yml`.
- O preflight confirmou PHP `>=8.1 <8.6`, dependências públicas estáveis, licença MIT, arquitetura, Threat Model, documentação `docs/ai`, `llms.txt`, exemplos, `.gitattributes` e `export-ignore`.
- O README registra a versão `0.1.0`, o comando de instalação com versão e medidas atuais do runtime. O CHANGELOG contém a seção datada da primeira release. SECURITY marca `0.1.x` como suportada.
- `composer validate --strict` passou. O Code Audit de conteúdo encontrou zero achados nos quatro arquivos de release.

## Tag e GitHub Release

- Tag anotada: `v0.1.0`.
- Objeto da tag: `f01c54e2821baf7075a9a17540e0fc04038341e4`.
- Alvo da tag: `19e039c42b7f067ebbb47ee1b20710058d12ffc3`.
- Tagger: Angelo Gouvea `<256850759+angelogouvea-lab@users.noreply.github.com>`.
- GitHub Release: [UI Live 0.1.0](https://github.com/gouveatech/ui-live/releases/tag/v0.1.0), criada pelo workflow oficial com `github.token` e permissão `contents: write`.
- Workflow Release: [run 51406369409](https://github.com/gouveatech/ui-live/actions/runs/51406369409), sucesso.
- ZIP distribuído: `gouveatech-ui-live-0.1.0.zip`, 112.209 bytes.
- SHA-256 do ZIP: `124428514585f3e28c6007aef590e87bb408e423218cb316c9174739d0dc0c89`.
- O asset `.sha256` publicado contém o mesmo digest. O ZIP baixado e `git archive v0.1.0` têm os mesmos 79 arquivos e hashes SHA-256 idênticos por arquivo; os arquivos de desenvolvimento e caminhos `export-ignore` não foram distribuídos.

## CI e verificações

- CI do commit de release: [run 51405703630](https://github.com/gouveatech/ui-live/actions/runs/51405703630), 15/15 jobs verdes.
- A matriz cobriu PHP 8.1–8.5 em Ubuntu e Windows, PHPUnit, PHPStan máximo, lint, ES Modules, Chrome real, consumidores limpos, Composer audit e Code Audit.
- Verificações locais: `composer check` passou, incluindo 121 testes e 559 asserções, lint de 94 arquivos, ES module audit, PHPStan e Composer audit online sem advisories.
- Chrome local: 1.061 asserções em Chrome 159. O processo precisou usar sessão PHP e perfil temporários próprios por restrição de escrita no diretório de sessões padrão do XAMPP.
- Na preparação anterior, um consumidor local baseado em archive passou com autoload padrão, classmap autoritativo, exemplos e integrações; naquela etapa isso ainda não substituía a homologação pública, agora concluída abaixo.
- O código funcional permanece idêntico ao auditado; a CI após a preparação confirmou os quatro reparos registrados na auditoria 038, inclusive execução browser e consumidores limpos.

## Tentativa inicial e bloqueio temporário do Packagist

- Em 23/12/2026, `composer show --all gouveatech/ui-live` consultou Packagist e retornou `Package "gouveatech/ui-live" not found`.
- Em consumidor Composer temporário, sem `repositories`, alias, dependência local ou substituição de `vendor`, `composer require gouveatech/ui-live:0.1.0` falhou porque o pacote não está no índice público.
- Naquele momento não havia referência Composer disponível nem sessão/credencial Packagist local para automatizar o cadastro. Nenhum segredo foi solicitado ou exposto.

## Resolução do bloqueio e homologação pública

- O Packagist agora indexa `gouveatech/ui-live` na versão estável `v0.1.0`. O consumidor foi criado do zero e instalado com `composer require gouveatech/ui-live:0.1.0`, sem `repositories`, aliases, versões dev, dependências locais ou substituição manual de `vendor`.
- `composer.lock` resolveu `gouveatech/ui-live` em `v0.1.0`; `source.reference` e `dist.reference` são `19e039c42b7f067ebbb47ee1b20710058d12ffc3`, o alvo da tag anotada.
- A instalação mínima resolveu 15 pacotes runtime (UI Live e 14 dependências transitivas), todos estáveis, sem pacotes dev. Form Builder `v0.1.1` e PHPUnit `10.5.67` foram acrescentados depois como dependências de teste do consumidor, exclusivamente para rodar o demo distribuído.
- ZIP dist do Packagist: 112.649 bytes, SHA-256 `0e9b58eb19f31497233dfb0b8cde6f551c5baa7fb22a56cd066385af2f42f112`; URL `https://api.github.com/repos/gouveatech/ui-live/zipball/19e039c42b7f067ebbb47ee1b20710058d12ffc3`.
- Os 79 arquivos do ZIP dist e os 79 instalados em `vendor/gouveatech/ui-live` têm SHA-256 idêntico aos arquivos de `git archive v0.1.0`.
- `composer validate --strict` passou e `composer audit --locked` online não encontrou advisories. O lock não tem aliases, caminhos locais nem versões dev.
- O autoload padrão e o classmap autoritativo carregaram `GouveaTech\UiLive\UiLiveResources` de `vendor/gouveatech/ui-live/src/UiLiveResources.php`.
- O exemplo distribuído `examples/basic-usage.php` passou seis verificações: renderização, ação, estado adulterado, ação não autorizada, ação desconhecida e rejeição de outro tenant.
- `DemoAppTest` executado com o demo distribuído e runtime de `vendor`: **21 testes, 138 asserções**. Inclui token CSRF inválido, HMAC adulterado, autorização, isolamento de tenant, frames e submissões sem JavaScript.
- O harness de navegador executado contra o runtime instalado passou **1.061 asserções em Chrome 159.0.8154.113**, cobrindo frames, controllers, ciclo de vida, cancelamento, listeners removidos, submissão com arquivo, fragmento hostil, CSS/`srcset` e fluxos sem JavaScript.
- A prova pública reusa a CI aprovada da release, [51405703630](https://github.com/gouveatech/ui-live/actions/runs/51405703630) (15/15), e não reabre a auditoria integral.

## Limitações

- A release documenta o limite de Trusted Types da versão 0.1.0 e a possibilidade de replay de estado assinado dentro do TTL; as ações com efeitos externos continuam exigindo idempotência ou estado servidor.
- Não foram alegados testes físicos nem validação com tecnologias assistivas. A homologação de navegador foi automatizada em Chrome real no CI e local.
