@AGENTS.md

<!-- O que vem abaixo vale só para sessões do Claude Code neste repositório. Os agentes do OpenBot têm
     instruções próprias no vault (agente/openbot/) e leem só o AGENTS.md. -->

## Obsidian Brain (memória técnica externa, só Claude Code)

Este projeto consulta o Brain global para padrões arquiteturais reutilizáveis.

- **Caminho local do Brain:** `C:\Users\lukas\git_projetos\Outros\Obsidian-ld\Obsidian-LD`
- **MCP server:** `obsidian-brain-mcp` v1.1 (tools: `brain_status`, `read_file`, `read_section`, `search_brain`)
- **Como usar:** prefira `read_section` quando souber a skill **e a seção**; `read_file` quando precisar do arquivo inteiro; `search_brain` só para descoberta; `brain_status` só na 1ª conversa em máquina nova.

### Quando consultar o Brain (regra mecânica)

| Tarefa                                                    | Skill primária                            |
| --------------------------------------------------------- | ------------------------------------------ |
| Criar/refatorar fluxo backend (Controller→Service→Repo)   | `Skills/dev/skill-layers.md`             |
| Regras de backend / Eloquent / queries                    | `Skills/dev/skill-back.md`               |
| Preencher DTOs a partir de model/request                  | `Skills/dev/skill-dto-filler.md`         |
| Revisão de segurança / discordância ativa                 | `Skills/dev/skill-secur.md`              |
| Escrever testes (PHPUnit)                                 | `Skills/dev/skill-qa.md`, `Skills/dev/skill-unit-tests.md` |
| Tela/UI nova (Blade + CSS + JS isolados)                  | `Skills/dev/skill-front.md`              |
| Setup Docker, deploy, CI/CD, cron                         | `Skills/dev/skill-infra.md`              |
| Documentar API (Swagger/OpenAPI)                          | `Skills/dev/skill-swagger-docs.md`       |
| Gerar collection Postman de um CRUD                       | `Skills/dev/skill-postman-crud.md`       |
| Mudança em banco/migration, criação complexa ou refatoração (ver "Quando há plano") | `Skills/ops/skill-planner.md` |
| Decisão arquitetural durável                              | `Skills/ops/skill-memory.md` (criar ADR) |

### Quando NÃO consultar o Brain

- Rename de variável/função
- Fix de typo / formatação
- Comando rápido (ex: "rode os testes", "abra o arquivo X")
- Pergunta puramente informativa sobre o código existente
- Qualquer tarefa mecânica que não envolva decisão arquitetural

## Agentes do Claude Code (globais)

- **`audit-code`** — auditor read-only: varre um fluxo a partir de um ponto de entrada e devolve um plano; o orquestrador grava em `/plans` só se houver item.
- **`refactor-code`** — executor: aplica um item aprovado do plano por vez; pode criar migrations/models/DTOs/services e rodar testes; nunca roda comando destrutivo de banco nem faz commit/push.
