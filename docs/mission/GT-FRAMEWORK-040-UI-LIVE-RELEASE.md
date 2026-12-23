# GT-FRAMEWORK-040 — UI Live 0.1.0 Release

## Retomada

- Feito e provado: release GitHub pública; tag anotada, ZIP e checksum conferidos; CI 15/15 verde.
- Decisões fechadas: código funcional permanece no SHA aprovado; nenhuma tag foi movida; sem alteração em `integration/i1`.
- Bloqueio atual: `gouveatech/ui-live` ainda não está registrado no Packagist e não há sessão/credencial Packagist disponível.
- Próximo passo: proprietário registra o pacote em <https://packagist.org/packages/submit>; depois repetir instalação pública e homologação Composer.

## Resultado

A release GitHub `v0.1.0` foi publicada. A homologação pública Packagist não pôde ser concluída porque o pacote ainda não está registrado. O consumidor público falhou corretamente ao resolver o pacote; a release não é declarada homologada pelo Packagist.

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
- O consumidor local baseado em archive passou com autoload padrão, classmap autoritativo, exemplos e integrações. Isso valida o candidato local e não substitui a homologação pública Packagist.
- O código funcional permanece idêntico ao auditado; a CI após a preparação confirmou os quatro reparos registrados na auditoria 038, inclusive execução browser e consumidores limpos.

## Packagist e homologação pública

- Em 23/12/2026, `composer show --all gouveatech/ui-live` consultou Packagist e retornou `Package "gouveatech/ui-live" not found`.
- Em consumidor Composer temporário, sem `repositories`, alias, dependência local ou substituição de `vendor`, `composer require gouveatech/ui-live:0.1.0` falhou porque o pacote não está no índice público.
- `source.reference` e `dist.reference` do Packagist não estão disponíveis enquanto o cadastro não existir. A tag GitHub aponta para `19e039c42b7f067ebbb47ee1b20710058d12ffc3`; isso não é apresentado como referência Composer.
- Não foi encontrada credencial ou sessão Packagist local para automatizar o cadastro. O cadastro precisa ser feito por uma conta proprietária autenticada em <https://packagist.org/packages/submit>.
- Como a instalação pública não resolveu, `composer validate --strict`, Composer audit e smoke funcional não foram apresentados como homologação pública. Esses passos precisam ser repetidos no consumidor Packagist depois do cadastro.

## Limitações

- A release documenta o limite de Trusted Types da versão 0.1.0 e a possibilidade de replay de estado assinado dentro do TTL; as ações com efeitos externos continuam exigindo idempotência ou estado servidor.
- Não foram alegados testes físicos nem validação com tecnologias assistivas. A homologação de navegador foi automatizada em Chrome real no CI e local.
- O marco Packagist permanece pendente de cadastro autenticado. Por isso a missão está bloqueada externamente, não concluída como homologação pública.
