# GT-FRAMEWORK-037-UI-LIVE: implementação do componente UI Live

**Retomada**
- Feito e provado: P1 candidato funcional em `ee47ac8` (commits `83d8fc1`, `9668f70`, `ee47ac8`). CI 51382903851 verde, 15 de 15 jobs. Suíte local: 121 testes e 559 asserções em PHP 8.5 e 8.1. Chrome real: 1052 asserções e 0 falhas.
- Decisões fechadas: o estado é assinado e não criptografado; o binding de sessão entra só no MAC; a mesma origem usa `Sec-Fetch-Site`/`Origin` porque o `gouveatech/http` não confia no `Host`; o `core` chega pelo `mvc`; sem tag, sem release, sem Packagist.
- Bloqueio atual: nenhum. Aguarda auditoria independente.
- Próximo passo: auditoria independente do P1; depois, a decisão do proprietário sobre a release 0.1.0.

| | |
|---|---|
| Agente | Claudinho (Claude Code) |
| Data | 23/12/2026 |
| Repositório | https://github.com/gouveatech/ui-live (público) |
| Pacote | `gouveatech/ui-live` 0.1.0, candidato. Sem tag, sem GitHub Release, sem Packagist. |
| Marco | P1: candidato funcional |
| SHA funcional | `ee47ac8` (`83d8fc1` implementação, `9668f70` correção da opcionalidade do Core, `ee47ac8` teste de origem IPv6) |

## 1. Arquitetura

As camadas e o fluxo estão em [docs/ARCHITECTURE.md](../ARCHITECTURE.md). Em resumo:

- **Estado (`State`):** `Property`, `StateSchema` e `Values`. Só aceitam bool, int, float finito, string UTF-8 limitada, enum, lista limitada e forma fixa (profundidade até 4). A validação é estrita e não converte tipos. Só propriedades `writable()` aceitam campo vindo do navegador.
- **Componentes e ações:** `LiveComponentInterface`, `LiveRegistry` explícito, `Action`/`Actions`. Toda ação declara `requires()` ou `public()`, e exatamente uma das duas. O navegador só nomeia uma ação registrada; nenhum método PHP é chamado pelo nome.
- **Segurança:** `StateCodec`, com token `v1.<kid>.<payload>.<mac>` e HMAC-SHA256 via `gouveatech/security` (`Base64Url`, comparação em tempo constante). O MAC tem separador de domínio. O binding de sessão/identidade entra só no MAC. Rotação de chaves por `StateKeyring`.
- **HTTP:** `LiveResponder` confere método, tipo de mídia, tamanho, mesma origem e CSRF. `LiveSubmission` faz o parse estrito. `LiveProcessor` segue uma ordem fixa de 8 verificações.
- **Frames:** `Frames::region()`, `FrameResponses` (página inteira ou só o frame, `Vary: X-GT-Frame`, 303 e `X-GT-Visit`).
- **Runtime:** `resources/js/ui-live.mjs`, um ES Module sem dependências. Faz parse inerte com `DOMParser`, `sanitize()`, morph com preservação, frames, componentes e controladores.
- **Integrações:** Assets, Core, MVC, Authorization, Multitenant e Session.

## 2. Contratos públicos

A lista completa está em [docs/CONTRACTS.md](../CONTRACTS.md): PHP, atributos HTML, cabeçalhos HTTP, eventos DOM e a API JS (`start`, `stop`, `register`, `Controller`, `visit`, `cancel`, `morph`, `sanitize`, `version`). A mesma página registra os contratos reservados para DataGrid, Calendários, Dashboards e Admin, que não foram implementados.

## 3. Dependências (estáveis, do Packagist)

| Pacote | Versão | Uso |
|---|---|---|
| gouveatech/security | 0.1.1 | HMAC, `Base64Url`, CSRF, relógio, cabeçalhos de segurança |
| gouveatech/http | 0.1.0 | `ResponseFactory`, requisição PSR-7 |
| gouveatech/ui | 0.1.1 | componentes, escape, `RenderScope`, temas |
| gouveatech/mvc | 0.1.0 | integração de templates (traz o `core` 0.1.0) |
| gouveatech/assets | 0.1.0 | publicação com hash, SRI e import map |
| design-system | 0.1.0 | transitiva, via ui |
| authorization, multitenant, session | 0.1.0, 0.1.0, 0.1.1 | integrações opcionais (dev) |
| form-builder | 0.1.1 | formulários da demonstração (dev) |
| minify | 0.1.2 | medição do runtime minificado (dev) |

Nenhum outro pacote foi alterado. Nenhum defeito em dependência publicada impediu o trabalho.

## 4. Tamanho do runtime

Medido por `php scripts/runtime-size.php`, com minificação pelo `gouveatech/minify` e gzip nível 9:

| Arquivo | Bruto | Bruto + gzip | Minificado | Minificado + gzip |
|---|---|---|---|---|
| ui-live.mjs | 25 285 B | 7 441 B | 20 034 B | 6 331 B |
| gouveatech-ui-live.css | 2 724 B | 1 070 B | 2 242 B | 892 B |

A meta do roadmap (cerca de 10 a 15 KB) é cumprida no tamanho transferido (6,2 KiB com gzip). Ela não é cumprida no minificado sem compressão (19,6 KiB). O `gouveatech/minify` remove espaços e comentários, mas não encurta identificadores. Não cortei limpeza de respostas, morph com preservação, acessibilidade nem a proteção contra respostas obsoletas para chegar à meta, como a missão determina.

## 5. Evidências de segurança

| Requisito | Evidência |
|---|---|
| Estado adulterado | `StateCodecTest`, `DemoAppTest::testTamperedStateIsRejected` (400 `state_invalid`), exemplo (passo 3), Chrome (feedback acessível) |
| Estado expirado | `StateCodecTest`, `DemoAppTest::testExpiredStateIsRejected` (409 `state_expired`) |
| Outro componente, aplicação ou tenant | `StateCodecTest`; `DemoAppTest::testStateOfOneTenantIsRefusedByTheOther` (403 `context_mismatch`); exemplo (passo 6) |
| Outra sessão | `DemoAppTest::testStateOfAnotherSessionIsRefused`; `IntegrationsTest` (`regenerate()` invalida o estado) |
| CSRF inválido ou ausente | `LiveResponderTest`; `DemoAppTest::testInvalidCsrfTokenIsRefused`; formulário de contato com token forjado |
| Requisição de outro site | `LiveResponderTest` (`Sec-Fetch-Site`, `Origin`, origens confiáveis, IPv6); `DemoAppTest::testCrossSiteRequestIsRefused` |
| Mass assignment | `LiveProcessorTest`; `DemoAppTest::testMassAssignmentOfServerOnlyStateIsRefused` (400 `mass_assignment`) |
| Payload malformado e limites | `LiveSubmissionTest`; `DemoAppTest::testMalformedPayloadsAreRefused` (colchetes, campo `_` extra, token inválido, 413) |
| Método arbitrário | `__construct` e `render` dão `unknown_action`; o `NoteComponent::dangerous()` público nunca é alcançável |
| Autorização a cada ação | `LiveProcessorTest` (o autorizador é chamado a cada vez e o handler não roda quando negado); demo: o papel Leitura recebe 403 e Gestão aprova; o pedido de outro tenant dá 422 |
| Objetos arbitrários | `PropertyTest`; o `json_decode` usa arrays associativos e não há `unserialize`; `LiveContext` e `StateKey` recusam serialização e ocultam segredos em `var_dump` |
| XSS | `LiveRendererTest` (escape em todo lugar); `DemoAppTest::testSearchTermIsEscaped`; fragmento hostil no Chrome (0 scripts ativos, 0 handlers, 0 URLs `javascript:`, SVG `data:` removido) |
| CSP estrita | `DemoAppTest::testHomeListsBothTenantsUnderAStrictPolicy` (nonce, sem `unsafe`, sem handlers ou estilos inline); Chrome sem nenhuma violação, exceto o relatório `base-uri` esperado no fragmento hostil |
| Sem `eval`, `new Function` ou HTML em string | `scripts/check-modules.php` e `RuntimeSourceTest`, sobre o fluxo de tokens do lexer do `gouveatech/minify` |

As garantias e os limites (assinado, não criptografado; sem prevenção de replay; assinatura não é autorização) estão em [docs/THREAT-MODEL.md](../THREAT-MODEL.md) e em [SECURITY.md](../../SECURITY.md).

### Defeitos encontrados e corrigidos nesta missão

1. `Action::requires()->public()` descartava a proteção em silêncio. Agora a política é única, e a segunda chamada lança `InvalidDefinitionException`.
2. Ids gerados dentro dos componentes podiam colidir com ids da página. Agora há um escopo de UI por componente (`LiveRenderer::idPrefix()`).
3. Toda requisição live era recusada como `cross_site`, porque a URI do `gouveatech/http` não tem host. A verificação foi reescrita sobre `Sec-Fetch-Site` e `Origin`.
4. Os alertas de falha anunciavam "Error:" em inglês nas páginas pt-BR. Agora `LiveMessages` tem `errorLabel` e `warningLabel` (pt-BR "Erro:"/"Atenção:"), e o mesmo vale para os alertas da demo.
5. O cookie de sessão da demo herdava `domain=.localhost` do `php.ini` do XAMPP, e o `Cache-Control` saía duplicado. Corrigido em `NativeDemoSession`.
6. O padrão da lista de aprovações estava fora do mínimo declarado. A própria validação da biblioteca apontou o erro, e ele foi corrigido.
7. A documentação e o teste de consumidor tratavam o `gouveatech/core` como opcional, mas ele chega pelo `gouveatech/mvc`. Corrigido em `9668f70`.

## 6. Testes e asserções

| Verificação | Resultado |
|---|---|
| PHPUnit, PHP 8.5.13 (Windows) | 121 testes, 559 asserções, OK (ordem aleatória, modo estrito) |
| PHPUnit, PHP 8.1.25 (Windows) | 121 testes, 559 asserções, OK |
| PHPStan nível máximo, sem baseline (src, tests, examples, scripts) | 0 erros |
| Lint PHP | 94 arquivos válidos |
| Verificação dos ES Modules | 2 módulos válidos; exportações e importações conferidas |
| `composer validate --strict` | válido |
| `composer audit` (online) | nenhum aviso |
| `examples/basic-usage.php` | 6 de 6 |
| Consumidor limpo (git archive do HEAD; 8.5 e 8.1) | aprovado com autoload padrão e autoritativo, com e sem as integrações opcionais |
| Code Audit 1.1.0 (`scan .`) | 114 arquivos, 0 achados |
| git-meta (`--range HEAD`, política do git-guard e `.gtaudit-policy.json`) | 0 achados |

Suítes: `unit` (State, Security, Http, Render, Frame, Component, Integration, Runtime) e `demo` (21 testes da aplicação em processo, cobrindo todos os fluxos sem JavaScript e os ataques).

## 7. Homologação visual (Chrome real)

`php scripts/browser-check.php` aprovado com 1052 asserções no Chrome 159.0.8154.113 headless, pelo DevTools Protocol, a partir do PHP e sem Node.js.

- **Matriz de layout:** 7 páginas × 2 esquemas × 8 larguras (320, 390, 768, 1024, 1280, 1440, 1600 e 1920) = 112 medições. `scrollWidth` igual à largura em todas (sem rolagem horizontal) e 0 falhas de contraste WCAG AA de texto e controles. Cores de tema e de tenant iguais aos valores do Design System. O tema fixado sobrepõe o esquema do sistema.
- **Componentes live:** clique e teclado (Enter). O foco, o mesmo elemento raiz e o mesmo `select` sobrevivem ao morph, sem recarregar. O campo gravável funciona. O estado adulterado é recusado com feedback acessível. A autorização funciona por papel, e a aprovação é feita pelo morph com chave.
- **Frames:** painel, busca durante a digitação (foco e valor mantidos), paginação com histórico (voltar e avançar sem recarregar), resposta obsoleta descartada, cancelamento, validação do contato no frame (3 erros) e redirecionamento 303.
- **Laboratório:** fragmento hostil neutralizado, falha 500 com nova tentativa, controladores ligados uma vez e 0 listeners depois do `disconnect` (`DOMDebugger.getEventListeners`), saída por `X-GT-Visit`.
- **Acessibilidade:** link de pular conteúdo e anel de foco visível (3 px, contraste 8,08), movimento reduzido e cores forçadas.
- **Sem JavaScript:** contador, busca, paginação, contato, tema e papel funcionam por navegação comum.
- **CSP:** controle positivo e nenhuma violação, exceto o `base-uri` esperado.

O relatório e as capturas ficam em `build/browser/` (fora do Git). Na CI, o artefato `browser-report-<os>` guarda os mesmos dados, para Ubuntu e Windows.

## 8. Matriz CI

Workflow `.github/workflows/ci.yml`. Execuções no `main`:

| Execução | SHA | Resultado |
|---|---|---|
| 51382449440 | `9668f70` | 15 de 15 jobs com sucesso |
| 51382903851 | `ee47ac8` (funcional) | 15 de 15 jobs com sucesso |

O commit deste relatório também dispara a CI. O resultado dele foi conferido depois do push.

| Job | Conteúdo |
|---|---|
| quality × 10 | PHP 8.1, 8.2, 8.3, 8.4 e 8.5 × Ubuntu e Windows: validate strict, lint, ES Modules, PHPUnit, PHPStan máximo, audit online, exemplo, tamanho |
| browser × 2 | Chrome real em Ubuntu e Windows, com PHP 8.5 |
| consumer × 2 | consumidor limpo em Ubuntu e Windows, com PHP 8.1, autoload padrão e autoritativo |
| code-audit | Code Audit v1.1.0 (`scan .`) e git-meta de todo o histórico |

## 9. Limitações reais

- **Meta de tamanho:** cumprida com gzip, não no minificado sem compressão (seção 4). Não é defeito: o minificador não renomeia identificadores, e cortar funções exigidas pela missão violaria a própria missão.
- **Trusted Types:** não suportados na 0.1.0, porque o `DOMParser.parseFromString()` é um sink de Trusted Types. Páginas que exigem `require-trusted-types-for 'script'` precisariam de uma política.
- **Relatório `base-uri`:** o navegador registra uma violação de CSP ao fazer o parse inerte de um fragmento com `<base>`, antes do `sanitize()`. Nada é aplicado.
- **Clientes sem `Sec-Fetch-Site` e sem `Origin`:** a verificação de mesma origem passa, e o token CSRF continua sendo o controle.
- **Uploads:** formulários com arquivo ficam com o envio nativo do navegador.
- **Ambiente local:** o PHP do XAMPP vem sem sodium. Rodei com `php.ini` temporários via `PHPRC`, só no processo, sem mexer na configuração do sistema. O MySQL e o PostgreSQL não se aplicam a este pacote, que não usa banco.
- **Não testado:** navegadores que não sejam Chrome e dispositivos reais.
- **Propriedade NTFS:** não verifiquei o proprietário dos arquivos criados, e não vi nenhuma anomalia de permissão.

## 10. Veredito

Candidato funcional P1 entregue. Todos os requisitos da missão foram implementados e verificados localmente e na CI. Nenhuma tag, release ou cadastro no Packagist foi feito. O pacote aguarda auditoria independente.
