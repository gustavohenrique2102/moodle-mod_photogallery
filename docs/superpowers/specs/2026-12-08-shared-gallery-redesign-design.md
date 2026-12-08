# mod_photogallery 2.0: galeria compartilhada, privacidade e redesenho

Data: 2026-12-08. Versão alvo: `v2.0.0`. Branch: `ccr-895a6cb2-230w3a`.

Mockups aprovados como referência visual: https://claude.ai/artifact/GMTr5U8AFcc2m7Ub4VhTLQ

## 1. Intenção

O plugin já foi aceito no diretório do Moodle. A versão 2.0 reúne três coisas, enviadas ao
GitHub **num único push**, só depois de tudo verificado localmente (o Actions tem limite de uso):

1. **Correções de bugs** já feitas e testadas: commits `4becaa4`, `ce4f76e` e `6ce5975`.
2. **Galeria compartilhada.** O professor pode deixar cada aluno enviar algumas fotos com um
   texto, para apresentações ("quem sou eu") ou registros de atividade. É um mural, não uma
   entrega: **sem nota e sem prazo**.
3. **Redesenho de todas as telas da galeria.** O visual deve ser moderno e centrado na foto, sem
   "cara de IA", e usar sempre a cor primária do tema do site.

## 2. Objetivos, não-objetivos e anti-objetivos

**Objetivos**
- O professor liga ou desliga as contribuições dos alunos em cada galeria.
- O limite por aluno é de 1, 2 ou 3 fotos, independente do limite de 100 fotos do professor.
- Uma caixa opcional "Exigir aprovação do professor" controla a moderação.
- A galeria respeita grupos, agrupamentos, papéis e a visibilidade da atividade do Moodle.
- A Privacy API é implementada por completo (LGPD): exportar e apagar os dados por usuário.
- Backup e restauração incluem as fotos dos alunos quando o backup tem dados de usuário.
- O mosaico, a galeria, o lightbox, o "Gerenciar galeria", o envio e a moderação são
  redesenhados.

**Não-objetivos**
- Nota, prazo, feedback por escrito e justificativa de rejeição. Para isso existe a Tarefa.
- Comentários e curtidas nas fotos.
- Mudar o visual do formulário de configuração da atividade. Ele continua sendo o formulário
  padrão do Moodle; só ganha uma seção nova (seção 5.1).
- Envio em janela modal. O envio é feito numa página própria.

**Anti-objetivos** (mesmo funcionando, seria um fracasso se acontecer)
- Um aluno ver a foto pendente de outro aluno, ou a foto de outro grupo em modo "grupos
  separados", por qualquer caminho: página, mosaico, miniatura ou URL direta do arquivo.
- Foto de aluno ficar no servidor com EXIF ou GPS (local da casa do aluno).
- Foto de aluno sobreviver a um pedido de exclusão da Privacy API.
- Cores fixas de marca no CSS: tudo deriva da primária do tema.
- Regressão nos bugs corrigidos na v1.0.1.

## 3. Restrições

- Moodle 5.2 (`requires = 2026042000`), PHP 8.3/8.4, PostgreSQL e MySQL. O CI usa o
  moodle-plugin-ci 4.5.11: phplint, phpcs (zero avisos), phpdoc, validate, savepoints, mustache,
  grunt e phpunit.
- **O grunt não roda neste ambiente**, porque o proxy bloqueia dependências baixadas do GitHub.
  O JavaScript novo e o `amd/build` só são conferidos no CI. Por isso o JS deve ser pequeno, e
  as telas funcionam sem JS, que entra apenas como melhoria. Antes do push, o builder deve tentar
  gerar o `amd/build` aqui (ver seção 8).
- Strings em `lang/en` e `lang/pt_br`.
- O código das fotos do professor (`metadata_manager`, `zip_importer`, `image_validator`)
  acabou de ser corrigido. O recurso novo deve **reutilizar** o validador e a sanitização, sem
  reescrever esses módulos.

## 4. Abordagens consideradas

- **A) Tabela e área de arquivos próprias para as contribuições (escolhida).** As fotos do
  professor ficam intactas, e privacidade, backup e grupos ficam limpos. É a opção com mais
  código novo.
- B) Reaproveitar `photogallery_image` com uma coluna de autor. Descartada: espalha regras do
  tipo "se for aluno" pela lógica de 100 fotos, ordenação e reconciliação, que é justamente onde
  estavam os bugs.
- C) Usar Base de dados ou Fórum. Descartada: não entrega a experiência de galeria.

O envio do aluno é feito numa **página própria**, escolhida pelo usuário: funciona sem JS novo,
no celular e com o gerenciador de arquivos do Moodle.

## 5. Design decidido

### 5.1 Configuração da atividade (`mod_form.php`)

Nova seção "Contribuições dos alunos":

| Campo | Tipo | Padrão |
|---|---|---|
| `allowsubmissions` | checkbox "Permitir que os alunos enviem fotos" | desligado |
| `maxpersubmitter` | select 1, 2 ou 3, "Fotos por aluno" | 1 |
| `requireapproval` | checkbox "Exigir aprovação do professor" | desligado |

Os dois últimos ficam ocultos (`hideIf`) quando `allowsubmissions` está desligado. Os campos
novos vão na tabela `photogallery` e no backup.

### 5.2 Dados

Tabela nova `photogallery_submission`:

| Campo | Notas |
|---|---|
| `id` | |
| `photogalleryid` | FK `photogallery.id` |
| `userid` | FK `user.id`, o autor |
| `groupid` | grupo no momento do envio (0 = sem grupo) |
| `caption` | TEXT, o texto do aluno, em texto puro e com limite de caracteres (ver seção 6) |
| `alttext` | CHAR(255), opcional; o texto alternativo de reserva é "Foto de {nome}" |
| `status` | 0 = pendente, 1 = publicada |
| `timecreated`, `timemodified` | |

Índices: `(photogalleryid, userid)` e `(photogalleryid, status)`.

Arquivos: área `submission`, com **itemid = id da contribuição** e um arquivo por item.
Miniaturas em uma área própria, `submissionthumbs`, com o mesmo itemid. **Não** se usa a área
`thumbs` do professor: ela é indexada por contenthash, servida a qualquer pessoa com `view`, e a
limpeza dela apagaria ou manteria miniaturas de alunos de forma errada.

A atualização de banco usa `db/upgrade.php` com savepoint. `version.php` fica com
`release = 'v2.0.0'` e um número de versão maior que o da última versão publicada.

### 5.3 Permissões

| Permissão | Arquétipos | Uso |
|---|---|---|
| `mod/photogallery:submit` (RISK_SPAM) | student | enviar, editar e apagar as **próprias** fotos |
| `mod/photogallery:moderate` | teacher (moderador), editingteacher, manager | aprovar e apagar qualquer foto de aluno, e ver as pendentes |

A permissão `manage` continua sendo só das fotos do professor. Visitantes nunca enviam.

### 5.4 Regras de negócio

- **Limite:** pendentes e publicadas somadas não passam de `maxpersubmitter`. A verificação é
  feita no servidor, dentro de uma trava (`media_lock` da galeria), para impedir dois envios
  simultâneos que ultrapassem o limite.
- **Envio:** a imagem passa pelo mesmo `image_validator` (tipos, tamanho e dimensões) e é
  **sanitizada na hora**: EXIF e GPS são removidos e a orientação é aplicada antes de gravar.
  Nada é deixado para o cron.
- **Sem aprovação:** o envio entra publicado.
- **Com aprovação:** o envio entra pendente. Uma foto publicada que tem o texto, o texto
  alternativo ou o arquivo alterado volta para pendente e some para a turma.
- **Apagar:** o aluno apaga a própria foto na hora, sem moderação (decisão do usuário). A
  moderação apaga qualquer foto de aluno. Apagar remove o registro, o arquivo e as miniaturas.
- **Aprovar:** pendente vira publicada. É possível aprovar várias de uma vez na fila.
- **O próprio aluno vê as suas fotos pendentes** com o selo "Aguardando aprovação". Os colegas
  não veem.
- **Cartão:** mostra o nome completo e a foto de perfil do autor, conforme a permissão de ver
  nomes do site.

**Escolhas minhas (podem ser corrigidas):**
- Se a aprovação for **desligada** depois, as pendentes **continuam pendentes** até alguém
  aprovar. Assim nada é publicado de surpresa.
- Se as contribuições forem **desligadas** depois, as fotos publicadas continuam visíveis, e os
  alunos não podem mais enviar, editar nem apagar. A moderação continua podendo apagar.
- Se o aluno **perder** a permissão `submit` ou sair do curso, as fotos continuam até alguém
  apagá-las, por exemplo pelo reset do curso ou pela Privacy API.

### 5.5 Grupos

- `FEATURE_GROUPS` e `FEATURE_GROUPINGS` passam a valer `true`.
- `groupid` guarda o grupo ativo do aluno no envio (`groups_get_activity_group`). Se o aluno
  pertence a vários grupos no modo separado e nenhum está ativo, a página pede para escolher.
- **Grupos separados:** sem `moodle/site:accessallgroups`, o usuário vê só as fotos de alunos
  dos seus grupos. Fotos com `groupid = 0` são vistas por todos.
- **Grupos visíveis:** todos veem tudo, com seletor de grupo.
- **As fotos do professor são sempre visíveis para todos.**
- A mesma regra vale **em todos os pontos**: página, mosaico do curso, lightbox, fila de
  moderação e `pluginfile`. Ela fica numa única função de consulta ("contribuições visíveis
  para o usuário X"), testada à parte.

### 5.6 Entrega de arquivos (`photogallery_pluginfile`)

As áreas `submission` e `submissionthumbs` são liberadas quando:
`require_course_login` passa, o usuário tem `view`, o registro da contribuição existe e é desta
galeria, **e** ele é o autor, **ou** tem `moderate`, **ou** a foto está publicada e é visível no
grupo do usuário (regra 5.5). Os mesmos cabeçalhos de segurança atuais continuam valendo.

### 5.7 Privacidade (LGPD)

`classes/privacy/provider.php` passa a implementar `metadata\provider`,
`core_userlist_provider` e `plugin\provider`:

- **Metadados:** a tabela `photogallery_submission` (userid, groupid, caption, alttext,
  status, datas), o subsistema `core_files` e uma nota de que as fotos do professor são
  conteúdo do curso, não dados pessoais.
- **Exportar:** por contexto, as contribuições do usuário (texto, situação, datas) e os
  arquivos.
- **Apagar:** por usuário, por lista de usuários e por contexto inteiro. Remove os registros,
  as áreas `submission` e `submissionthumbs` daqueles itens. Os registros de log ficam a cargo
  do logstore do Moodle.

As strings `privacy:metadata:*` ficam em en e pt_br.

### 5.8 Eventos, backup, reset e exclusão

- **Eventos novos:** `submission_created`, `submission_updated`, `submission_approved` e
  `submission_deleted`.
- **Backup:** quando há userinfo, o backup inclui `submissions/submission` (com
  `annotate_ids` de user e group) e a área `submission`. As miniaturas são regeneradas, não
  copiadas.
- **Restauração:** mapeia userid, groupid e o itemid dos arquivos. Os arquivos restaurados
  passam pela sanitização como as fotos do professor.
- **Reset do curso:** uma caixa "Apagar fotos enviadas pelos alunos"
  (`photogallery_reset_course_form_definition` e `photogallery_reset_userdata`).
- **Exclusão da atividade:** apaga as contribuições junto.

### 5.9 Telas (seguir os mockups)

Regra visual geral:
- todo destaque usa `var(--bs-primary)` e `--bs-primary-rgb`;
- os fundos e textos usam as variáveis `--bs-body-*`, o que garante o modo escuro;
- sem gradientes e sem sombras decorativas;
- cantos de 6 px e a fonte do tema;
- as únicas cores fixas aceitas são os véus pretos neutros sobre as fotos.

1. **Mosaico na página do curso:** capa grande e grade conforme o `previewcount`:

   | Fotos | Arranjo |
   |---|---|
   | 3 | capa 2×2 + 2 empilhadas |
   | 4 | capa alta + 3 |
   | 5 | capa + 2×2 |
   | 6 | capa + 5 em L |
   | 8 | capa + 6 (5×2) |
   | 9 | capa + 8 (4×3) |
   | 12 | capa + 11 (5×3) |

   - "+N" aparece na última foto quando há mais fotos.
   - Abaixo ficam os botões "Abrir galeria" e, para quem pode enviar, "Enviar minha foto".
   - **Escolha minha:** primeiro vêm as fotos do professor, na ordem definida; as vagas que
     sobrarem são preenchidas com as fotos de alunos visíveis para o usuário, das mais novas para
     as mais antigas.
2. **Galeria completa (`view.php`):**
   - layout em colunas (masonry com CSS `columns`), sem cortar as fotos;
   - abas "Todas / Do professor / Da turma", que só aparecem quando há contribuições;
   - seletor de grupo padrão do Moodle;
   - cartões de aluno com autor e texto;
   - na foto do próprio aluno: o selo de pendente e as ações "Editar" e "Apagar".
3. **Lightbox:** escuro, com setas, contador, autor, legenda, faixa de miniaturas, teclado
   (setas e Esc) e foco preso dentro dele. Ele substitui o `amd/src/lightbox.js` atual.
4. **Gerenciar galeria (`editmetadata.php`):**
   - grade de miniaturas com painel lateral para a legenda e o texto alternativo;
   - aviso nas fotos sem texto alternativo;
   - reordenação por arrastar (JS) **e** por botões mover para cima e para baixo, que funcionam
     sem JS e pelo teclado; o salvamento é feito pelo formulário atual;
   - para quem tem `moderate`, uma aba "Moderação" com contagem de pendentes.
5. **Moderação (`moderate.php`):**
   - fila de pendentes com miniatura, autor, grupo e texto;
   - ações "Aprovar" e "Apagar" em cada item, mais "Aprovar selecionadas";
   - o selo "Editada após aprovação" aparece quando a foto voltou para a fila.
6. **Enviar ou editar foto (`submit.php`):**
   - formulário moodleform com filepicker (1 arquivo, tipos permitidos), texto com contador,
     texto alternativo opcional e aviso de revisão quando a aprovação é exigida;
   - mostra o contador "Você enviou X de N".

## 6. O que fica para o builder

- A divisão em classes, por exemplo um `local\submission_manager` para a regra de negócio e
  as consultas de visibilidade. Os nomes dos templates.
- O limite exato do texto do aluno. Sugestão: 500 caracteres.
- O número da versão (`YYYYMMDDXX`), desde que maior que a última versão publicada.
- Detalhes de CSS dentro da regra visual.

## 7. Verificação antes do único push

1. Testes PHPUnit novos:
   - regras de limite, aprovação, re-moderação e exclusão;
   - visibilidade por grupo (separados, visíveis, sem grupos, accessallgroups);
   - `pluginfile` para autor, colega, outro grupo, moderador e pendente;
   - Privacy API, com o `provider_testcase` do core;
   - backup e restauração com e sem userinfo;
   - reset do curso;
   - os eventos.
2. A suíte completa, os testes de regressão da v1.0.1 e o
   `core_privacy\privacy\provider_test` do core verde com o plugin instalado.
3. phplint, phpcs com zero avisos, phpdoc, validate, savepoints e mustache, todos locais.
4. Upgrade testado a partir de um banco com a v1.0.0 instalada.
5. Prints das telas no Moodle local (Playwright), no tema claro e no escuro, comparados aos
   mockups.
6. **O grunt e o `amd/build`.** Tentar instalar as dependências do npm sem o pacote vindo do
   GitHub para rodar `grunt amd` e `grunt stylelint` aqui. Se não der, avisar o usuário antes
   do push de que esse passo só é verificado no CI.
7. Só então pedir ao usuário para enviar: **um push, uma execução do Actions**.
