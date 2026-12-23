# GOUVEATECH — GT-FRAMEWORK-038-UI-LIVE-AUDIT

**Retomada**
- Feito e provado: revisão independente, correções, suíte PHP, consumidor Composer e Chrome real; commit funcional `b8362e7d6dad84598edbaa791ed8a8ce541edc3e` e CI 51397312608 com 15/15 jobs verdes.
- Decisões fechadas: manter os contratos PHP e o desenho do pacote; Trusted Types e prevenção de replay permanecem limites documentados da 0.1.0.
- Bloqueio atual: nenhum na auditoria; nenhuma tag, GitHub Release ou publicação Packagist foi criada.
- Próximo passo: eventual publicação somente em missão própria; esta auditoria encerra sem publicar.

| Campo | Valor |
|---|---|
| Agente | Capivara (Codex) |
| Data | 23/12/2026 |
| Repositório | `gouveatech/ui-live` |
| Pacote | `gouveatech/ui-live` 0.1.0, candidato |
| SHA funcional informado pela missão | `ee47ac8` |
| HEAD documental inicial da auditoria | `0f62bcdbc9f1551ee4fd3ec87a13857dd70aa690` |
| SHA final do código auditado | `b8362e7d6dad84598edbaa791ed8a8ce541edc3e` |
| CI do código auditado | [51397312608](https://github.com/gouveatech/ui-live/actions/runs/51397312608) — 15/15 aprovados |

## 1. Escopo e método

Auditoria independente do candidato 0.1.0: contratos, PHP, HTTP e segurança, módulos JavaScript, integração,
consumidor, responsividade e acessibilidade. As evidências incluem inspeção direta do código, reprodução no
laboratório local com dados sintéticos, correções, regressões, `composer check`, instalação descartável e CI.

Nenhum pacote dependente foi editado. O trabalho não criou tag, Release ou versão Packagist e não implantou
produção.

## 2. Defeitos identificados e corrigidos

| Achado reproduzido ou verificado | Causa | Correção e regressão |
|---|---|---|
| Alterar `data-gt-action` deixava o listener anterior ativo. No caso adversarial, o clique após trocar para uma ação inválida ainda aumentava o contador; remover o atributo também não removia o listener. | O runtime guardava apenas um conjunto de descritores já vistos e não reconciliava as mudanças do DOM. | Cada controlador agora compara os listeners anexados com os descritores atuais e remove os obsoletos. Chrome verifica troca, remoção, reintrodução e desconexão; após desconectar, não resta listener. |
| `stop()` deixava uma submissão debounced ocorrer e não abortava requisições live. A remoção do componente também deixava a requisição ativa. | Timers e estados live ficavam em `WeakMap`s não iteráveis e só os frames eram cancelados por `stop()`. | Estados live ativos agora são rastreados; `stop()` e desconexão limpam debounce, invalidam o token de resposta, abortam fetch e limpam estado busy. Regressões confirmam zero submissões pendentes, aborto, desconexão e rejeição de uma resposta tardia mesmo quando o stub ignora AbortSignal. |
| Submeter um formulário live com arquivo era interceptado e enviado como corpo URL-encoded nulo. | O ramo live chamava `preventDefault()` antes de verificar se `FormData` continha arquivo. | O runtime agora deixa o submit seguir pelo caminho nativo quando há arquivo e não tenta live refresh em um formulário com controles de arquivo. Chrome observa `defaultPrevented=false` e zero chamadas a `fetch`. |
| `srcset` permanecia em fragmentos higienizados e iniciava uma requisição. Antes da correção, o laboratório observou o atributo e uma requisição local. | O sanitizador cobria atributos URL individuais, mas não `srcset`; também não removia `<style>` e `style`. | O sanitizador remove `srcset`, elementos `style` e atributos inline `style`. A regressão verifica DOM final sem CSS inline ou `srcset` e sem requisições aos canários locais. O iframe removido também não inicia pedido antes de ser removido no Chrome. |

Não foi encontrado outro defeito corrigível no escopo após as correções e a regressão integral. O evento CSP `base-uri`
para `<base>` e o comportamento de Trusted Types são limites descritos na seção 6.

## 3. Segurança PHP e HTTP

- **Estado:** HMAC-SHA256 com separador `gouveatech/ui-live:state:v1`, key id e binding contextual no MAC; verificação em tempo constante antes de decodificar claims. A chave ativa assina e as anteriores podem validar tokens durante rotação.
- **Expiração e contexto:** TTL limitado a 24 horas, skew de 60 segundos, validade de `iat`/`exp` e comparação de componente, aplicação e tenant. A integração de sessão deriva o binding do ID da sessão; regeneração invalida tokens anteriores.
- **Integridade e autorização:** valores passam por schema tipado e fechado; somente campos `writable()` aceitam updates. A lista de ações é explícita; o browser não invoca métodos PHP por nome. Toda ação protegida volta a consultar o authorizer, que nega por padrão. O aplicativo deve carregar recursos dentro do escopo do tenant e autorizar o recurso atual.
- **CSRF e origem:** POST e `application/x-www-form-urlencoded` são obrigatórios; CSRF é verificado em todo request. `Sec-Fetch-Site`, quando presente, aceita somente `same-origin`; sem esse cabeçalho, `Origin` é comparado ao URI confiável ou às origens configuradas. Clientes sem ambos continuam dependendo do token CSRF, conforme documentado.
- **Limites e parsing:** limites de corpo, campos, nomes, valores e argumentos; campos aninhados por colchetes, duplicados, inválidos, reservados inesperados e UTF-8 incorreto são recusados. O JSON de estado é decodificado como arrays com profundidade limitada; não se usa `unserialize()` nem se aceitam objetos como estado.
- **Replay e confidencialidade:** o token é assinado, não criptografado; claims são legíveis por quem recebe a página. Não há prevenção de replay dentro do TTL. São limites de projeto documentados: ações com efeitos externos devem ser idempotentes ou protegidas por estado de servidor.
- **Falhas e informações sensíveis:** erros HTTP usam códigos estáveis; respostas runtime são `no-store`; não incluem segredo de binding ou chave. `StateKey` oculta o segredo no debug e proíbe serialização.
- **DOM/CSS:** o runtime não usa `innerHTML`, `eval`, `Function`, `document.write` ou timers em string. Respostas são sanitizadas antes de morph; o caso `srcset` e CSS acima foi adicionado à suíte real de Chrome.

## 4. Contratos, integração e dependências

Contratos PHP e APIs públicas existentes foram preservados. Não houve alteração no Validator, em bibliotecas
publicadas, em requisitos de negócio ou em versões de dependências. `composer.json` continua exigindo versões
estáveis, PHP `>=8.1 <8.6`, com integrações opcionais separadas em `suggest`/`require-dev` e autoload PSR-4.

A verificação Composer executou o pacote distribuído a partir de `git archive`: instalação em consumidor limpo,
validação strict, audit, exemplo e smoke test com autoload PSR-4 e classmap autoritativo. As integrações opcionais
estáveis também foram instaladas, carregadas e verificadas; compilação de Assets e binding de tenant passaram.

## 5. Evidências e testes

### Execução local

- `composer validate --strict`: aprovado.
- Lint PHP: 94 arquivos válidos.
- Auditoria ES Modules: runtime com 5.832 tokens; exports conferidos.
- PHPUnit: 121 testes, 559 asserções, PHP 8.5.13.
- PHPStan máximo, sem baseline: aprovado, zero erros.
- `composer audit --locked` online: nenhum advisory.
- Consumidor limpo: install, validate, audit, conteúdo distribuído, smoke, exemplo, autoload padrão, classmap autoritativo, integrações, tenant binding e build de assets aprovados.
- Chrome real: `Chrome/159.0.8154.113`, host Windows, PHP 8.5.13, servidor local loopback, 1.061 asserções.
- Tamanho atual do runtime: 27.248 B bruto / 7.813 B gzip; minificado 21.530 B / 6.615 B gzip. CSS: 2.724 B / 1.070 B; minificado 2.242 B / 892 B.

### Chrome e acessibilidade

O navegador real cobriu 320, 390, 768, 1024, 1280, 1440, 1600, 1920 px; temas claro/escuro e dois tenants;
overflow horizontal, contraste WCAG AA, navegação por teclado, foco visível, movimento reduzido, cores forçadas e
fluxos essenciais sem JavaScript. Também cobriu live actions por clique/teclado, preservação de identidade e
entrada, updates, estado adulterado, autorização, frames, histórico, paginação, busca, formulário inválido/válido,
redirect, concorrência, cancelamento, falha HTTP, desconexão, submissão de arquivo e fragmentos hostis.

Isso não é teste em aparelho físico nem validação com leitor de tela/tecnologia assistiva. Nenhuma dessas
validações é alegada.

### CI

O workflow `CI` no SHA `b8362e7d6dad84598edbaa791ed8a8ce541edc3e` terminou com **15/15 jobs verdes**:

- 10 jobs de qualidade: PHP 8.1, 8.2, 8.3, 8.4 e 8.5 em Ubuntu e Windows;
- 2 homologações Chrome real: Ubuntu e Windows;
- 2 consumidores Composer limpos: Ubuntu e Windows, PHP 8.1;
- 1 job Code Audit e metadados Git.

Code Audit local 1.1.0 (`scan --changed`): 0 achados. `git-meta` para `origin/main..HEAD` antes do push:
0 achados de autoria. O job Code Audit do CI também passou.

## 6. Limitações comprovadas e validação de Trusted Types

- **Trusted Types:** Chrome reportou `window.trustedTypes` disponível e bloqueou `DOMParser.parseFromString()` com string quando a política `require-trusted-types-for 'script'` foi ativada. O runtime 0.1.0 não fornece política Trusted Types; páginas que exigem essa diretiva não são compatíveis. A limitação já era documentada e foi confirmada no navegador.
- **Relato CSP de `<base>`:** ao fazer parsing inerte do fragmento, Chrome registrou violação `base-uri` antes do sanitizador retirar `<base>`. `document.baseURI` permaneceu na origem local; nada foi aplicado ou seguido. A mensagem CSP é esperada, não um desvio funcional.
- **Estado:** tokens assinados são legíveis e podem ser repetidos até a expiração. O host da aplicação deve evitar segredos/dados pessoais no estado e proteger efeitos colaterais com autorização/estado de servidor.
- **Assistive tech:** não houve teste com leitor de tela ou dispositivo físico; somente semântica/contraste/foco e emulação de preferências no Chrome.

Essas limitações não impedem a release planejada da 0.1.0 dentro dos contratos documentados. Nenhum defeito
corrigível identificado permanece.

## 7. Commits e publicação

- Commit funcional e auditado: `b8362e7d6dad84598edbaa791ed8a8ce541edc3e` — `fix(ui-live): close runtime lifecycle and sanitization gaps`.
- Push: `main` atualizado em fast-forward; sem force push e sem alterar outros pacotes.
- O commit deste relatório é documental e fica acima do SHA funcional auditado. O SHA documental final e sua CI
  são confirmados no encerramento da missão; não alteram o SHA funcional auditado acima.
- Sem tag, GitHub Release ou publicação no Packagist, conforme escopo.

## Veredito

# APROVADO PARA RELEASE

A implementação 0.1.0 pode seguir para a missão de publicação. Esta aprovação não cria nem autoriza uma release
nesta missão.
