# UI redesign inventory and review checklist

Inventory cross-checked against all 17 PHP files under `app/pages/` (16 rendered
surfaces and the legacy redirect),
`api/navbar/index.php`, `server/funcs/access.php`, and the role/access checks in
each page. Admin navigation is grouped into Reports, Production, Users and
Settings. Non-admin users with `estoque.visualizar` receive Operations links;
the Gerente role receives the single-page stock terminal without the shell
navbar. Direct page/API authorization remains enforced by the existing access
helpers.

The shared visual system is loaded by the shell, login, both error pages and all
16 rendered pages. Admin and manager routes were opened with seeded test accounts
at the viewports below. Before and after shell, page, login and modal captures are
attached to the delivery comment.

| Surface / route | Profile and access | Key states and components | Visual migration | Runtime review |
| --- | --- | --- | --- | --- |
| `/login.php` | Signed-out user | Initial, required fields, loading, rejected credentials, success toast | Shared system applied; login layout restyled | Before/after login screenshots; successful seeded login verified. Rejected credentials not exercised |
| `/logout` | Any signed-in user | Session end and redirect | Redirect only; no independent visual page | Not exercised in this pass |
| `/` and `/app/` shell | Admin, manager, permitted operator | Profile, factory context, menu, skeleton, iframe loading, offline/online, full screen | Shared system applied; grouped sidebar styling and current-route state; manager shell remains navbar-free | Admin navigation and mobile sidebar toggle checked; manager has no shell navbar at both tablet orientations |
| `/?fabricas` | Admin | Table, empty/loading/error, connect/edit modals and validation | Shared system applied | Desktop/mobile reviewed; connect modal opened; before/after captures |
| `/?fabricas/loja` | Admin | Available/empty stores, selection, cancel, save, errors | Shared system applied | Direct page returned 200; seed has no pending factory; other states unverified |
| `/?marcas` | Admin | Factory selection, list, create/edit/delete, products and errors | Shared system applied | Loaded at admin desktop/mobile sizes; action states not exercised |
| `/?usuarios` | Admin | Table, search/configuration, add/view/edit/delete dialogs, permissions and errors | Shared system applied | Loaded at admin desktop/mobile sizes; action states not exercised |
| `/?cargos` | Admin | Roles table, add/view/delete and permission editor | Shared system applied | Loaded at admin desktop/mobile sizes; action states not exercised |
| `/?producao-turnos` | Admin | Factory, shift form/list, create/edit/reset, time validation, empty/error | Shared system applied | Loaded at admin desktop/mobile sizes; action states not exercised |
| `/?producao-metas` | Admin | Factory, targets, loading/empty, validation/save feedback | Shared system applied | Loaded at admin desktop/mobile sizes; action states not exercised |
| `/?producao-objetivos` | Admin | Factory/brand/product, computed/editable references, create/order/edit, empty/error | Shared system applied | Loaded at admin desktop/mobile sizes; action states not exercised |
| `/?producao-alertas` | Admin | Recurring/system alerts, create/edit/disable and related navigation | Shared system applied | Loaded at admin desktop/mobile sizes; action states not exercised |
| `/?producao-alerta-imediato` | Admin | Active shifts, target/message/deadline, send/confirm/failure | Shared system applied | Loaded at admin desktop/mobile sizes; action states not exercised |
| `/?producao-webhook` | Admin | Configuration, validation, save and error | Shared system applied | Loaded at admin desktop/mobile sizes; action states not exercised |
| `/?producao-analise` | Admin | Filters, results, empty/error and execution details/photos/events | Shared system applied | Loaded at admin desktop/mobile sizes; action states not exercised |
| `/?producao-admin` | Admin legacy route | Compatibility redirect to shift settings | Legacy path now opens Turnos directly | Alias tested on desktop/mobile; direct page redirects to the same route |
| `/?estoque` | Manager | No active shift, choose shift/team, attendance camera, active shift, pause/resume/end, alerts, targets, timeline | Shared system applied; tablet portrait/landscape terminal styling and touch sizing | Portrait/landscape route reviewed in pre-production; active shift/camera states unverified |
| `/?estoque/entrada-carrinho` | Manager/operator | Select, submit, confirmation, validation/error and overlapping alerts | Shared system applied | Portrait/landscape route loaded; operation states unverified |
| `/?estoque/saida-bobina` | Manager/operator | Step selection, quantity, confirm, history/empty/error | Shared system applied | Portrait/landscape route loaded; operation states unverified |
| `/?estoque/saida-concentrado` | Manager/operator | Step selection, quantity, confirm, history/empty/error | Shared system applied | Portrait/landscape route loaded; operation states unverified |
| `/err/401.php` | Any | Unauthorized status and recovery | Shared system applied | Shared system applied; not separately captured |
| `/err/404.php` | Any | Not found and recovery | Shared system applied | Shared system applied; not separately captured |
| Shared forms, tables, dialogs, notifications and states | All profiles | Focus, disabled, validation, loading, empty, success, error, touch and narrow viewport | Tokens and shared component styling applied across routed surfaces | Responsive route loads checked; failure/offline/empty/validation states not exhaustively exercised |

## Verification matrix

| Viewport/profile | Required routes | Status |
| --- | --- | --- |
| Admin desktop | Admin routes and shell | All menu routes loaded; menu state checked |
| Admin tablet portrait | Admin routes and shell | All menu routes loaded |
| Admin tablet landscape | Admin routes and shell | All menu routes loaded |
| Admin mobile | Admin routes, dialogs and tables | All menu routes loaded; factory actions fit; sidebar opens |
| Manager tablet portrait | Terminal and three inventory operations | 4 routes loaded; no navbar; utility controls present |
| Manager tablet landscape | Terminal and three inventory operations | 4 routes loaded; no navbar; utility controls present |
| Manager desktop/mobile smoke pass | Terminal and operations | All four routes loaded at both sizes |

## Before / after evidence

Before/after captures were made on the original commit and updated commit using
the isolated seeded test app. They cover admin desktop/mobile, manager tablet
portrait/landscape, login and the factory connect modal. Browser review checked 60
authenticated route loads (11 admin routes and four manager routes across their
four target sizes/orientations); all reached their expected page titles without
document-level horizontal overflow. The legacy production route was also checked
and now opens its shift-settings destination. A wide analysis table scrolls inside its own frame on mobile. The
local app used a separate Docker network and database volume; the default
compose stack was not used.

## Revisão estrutural — etapa operacional

Esta etapa mantém as 16 superfícies renderizadas, suas rotas e permissões. O inventário anterior continua sendo a lista de cobertura por rota; as alterações transversais e os pontos revistos nesta rodada estão rastreados abaixo.

| Área revisada | Mudança estrutural | Revisão nesta rodada |
| --- | --- | --- |
| Navegação administrativa | A resposta original da navbar continua intacta; o cliente agrupa análise e alerta imediato, planejamento, comunicações, acesso e estrutura. | 11 rotas administrativas abriram os títulos esperados; agrupamento e filtro revisados em desktop e celular. |
| Busca da navegação | Campo persistente filtra páginas pelo nome; `/` abre a busca e `Esc` limpa. | Busca isolou alerta imediato, expandiu o grupo correspondente e limpou com Escape. |
| Contexto da fábrica | Seletor saiu do menu de conta e ficou no cabeçalho administrativo. | Seletor e largura móvel conferidos; gerente mantém seletor na barra própria. |
| Terminal do gerente | Objetivos aparecem depois do total produzido, junto às métricas do turno; ações e estados continuam no terminal de página única. | As quatro rotas operacionais abriram em retrato/paisagem; sem navbar e com barra própria. |
| Demais páginas e fluxos | Estruturas, formulários, tabelas, filtros e modais mantêm a entrega anterior. | O browser abriu as 11 rotas administrativas; conteúdo de integração Gestão Click não foi validado porque a fábrica de teste usa credenciais fictícias. Sem mudanças de regra, API, permissão ou persistência. |

| Perfil e viewport | Resultado da rodada |
| --- | --- |
| Admin — desktop (1440 px) | Revisado: página de análise, grupos e seletor visíveis no cabeçalho. |
| Admin — tablet (768/1024 px) | Revisado em 768 e 1024 px; menus e seletor cabem no cabeçalho. |
| Admin — celular (390 px) | Revisado: menu lateral abre, busca e grupos funcionam; sem overflow horizontal. |
| Gerente — tablet retrato (768 px) | Revisado: pré-produção e barra própria, sem navbar; objetivo não duplica antes da produção. |
| Gerente — tablet paisagem (1024 px) | Revisado: terminal sem navbar e controles próprios visíveis na orientação horizontal. |

Capturas comparativas desta rodada estão em `ui-redesign-evidence/stage-*`. As imagens `stage-before-*` reaproveitam as capturas `page-after-*` da rodada anterior como estado anterior da nova organização.
