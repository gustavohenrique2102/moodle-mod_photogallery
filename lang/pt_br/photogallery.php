<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Portuguese language strings for the Photo gallery activity.
 *
 * @package   mod_photogallery
 * @copyright 2026 Gustavo Soares
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['allowsubmissions'] =
    'Permitir que os alunos enviem fotos';
$string['allowsubmissions_help'] =
    'Quando ativado, cada aluno pode enviar as próprias fotos com um texto curto, por exemplo para se apresentar ou para registrar uma atividade. As fotos não recebem nota.';
$string['alttexttoolong'] =
    'O texto alternativo não pode ter mais de {$a} caracteres.';
$string['animatedimagenotsupported'] =
    'A fotografia "{$a}" é animada. Apenas imagens estáticas JPEG, PNG e WebP são permitidas.';
$string['approvalisoff'] =
    'As fotos dos alunos são publicadas sem aprovação.';
$string['approvalison'] =
    'A aprovação do professor está ligada.';
$string['approve'] =
    'Aprovar';
$string['approveall'] =
    'Aprovar todas desta página';
$string['awaitingapproval'] =
    'Aguardando aprovação';
$string['backtogallery'] =
    'Voltar para a galeria';
$string['batchuploadinfo'] =
    'Para enviar várias fotografias de uma vez, selecione os arquivos no computador e arraste todos para a área acima.';
$string['captiontoolong'] =
    'O texto não pode ter mais de {$a} caracteres.';
$string['changesetting'] =
    'Alterar';
$string['classphotos'] =
    'Fotos da turma';
$string['completiondetail:submissions'] =
    'Fotos publicadas: {$a}';
$string['completionsubmissions'] =
    'O aluno precisa ter esta quantidade de fotos publicadas';
$string['completionsubmissions_help'] =
    'A atividade é concluída quando o aluno tem pelo menos esta quantidade de fotos visíveis para a turma. Fotos aguardando aprovação ou devolvidas com comentário não contam.';
$string['completionsubmissionsneedsubmissions'] =
    'Ative "Permitir que os alunos enviem fotos" para usar esta condição.';
$string['completionsubmissionstoomany'] =
    'A quantidade de fotos não pode ser maior que o limite de fotos por aluno.';
$string['coveralwaysfirst'] =
    'Capa, sempre a primeira';
$string['coverheading'] =
    'Imagem em destaque';
$string['coverimage'] =
    'Imagem em destaque';
$string['coverimage_help'] =
    'Esta imagem será exibida em primeiro lugar e ocupará a posição principal do mosaico. Caso nenhuma imagem seja adicionada, a primeira fotografia da galeria será usada automaticamente.';
$string['deletephoto'] =
    'Apagar foto';
$string['deletephotoconfirm'] =
    'Apagar esta foto? Não será possível desfazer.';
$string['downloadbusy'] =
    'Há muitos downloads desta galeria sendo preparados. Tente de novo em alguns minutos.';
$string['downloadfile'] =
    'Baixar arquivo ZIP';
$string['downloadintro'] =
    'O arquivo ZIP é preparado em segundo plano e fica disponível por um dia. Você recebe uma notificação quando ele estiver pronto. Você mantém um arquivo preparado por galeria: preparar outro, de qualquer grupo, substitui o anterior. Limite: {$a->files} fotos ou {$a->size}.';
$string['downloadoutdated'] =
    'O arquivo ZIP preparado não corresponde mais à galeria, ou ao que você pode ver nela, e foi removido. Prepare de novo para obter as fotos atuais.';
$string['downloadprepare'] =
    'Preparar arquivo ZIP';
$string['downloadprepareagain'] =
    'Preparar de novo com as fotos atuais';
$string['downloadpreparing'] =
    'Seu download está sendo preparado. Volte a esta página ou abra o link da notificação.';
$string['downloadreadyinfo'] =
    'Preparado em {$a->time} ({$a->size}).';
$string['downloadzip'] =
    'Baixar fotos (ZIP)';
$string['editedafterapproval'] =
    'Alterada depois de aprovada';
$string['editmetadata'] =
    'Gerenciar galeria';
$string['editmetadatatitle'] =
    'Gerenciar galeria: {$a}';
$string['editphoto'] =
    'Editar minha foto';
$string['eventimagemetadataupdated'] =
    'Metadados da imagem atualizados';
$string['eventsubmissionapproved'] =
    'Foto de aluno aprovada';
$string['eventsubmissioncreated'] =
    'Foto de aluno enviada';
$string['eventsubmissiondeleted'] =
    'Foto de aluno apagada';
$string['eventsubmissionreturned'] =
    'Foto de aluno devolvida';
$string['eventsubmissionupdated'] =
    'Foto de aluno alterada';
$string['featuredimagefixed'] =
    'A imagem em destaque permanece na primeira posição. Para substituí-la, edite as configurações da galeria.';
$string['featuredimageposition'] =
    'Posição 1 — imagem em destaque fixa';
$string['feedbackfor'] =
    'O que {$a} deve ajustar?';
$string['feedbackfromteacher'] =
    'Comentário do professor';
$string['feedbackhelp'] =
    'A foto fica escondida da turma até o aluno enviar de novo.';
$string['feedbackrequired'] =
    'Escreva um comentário para o aluno saber o que ajustar.';
$string['feedbacksent'] =
    'Comentário enviado ao aluno';
$string['feedbacktoolong'] =
    'O comentário pode ter no máximo {$a} caracteres.';
$string['filterall'] =
    'Todas';
$string['filterphotos'] =
    'Filtrar fotos';
$string['filterstudents'] =
    'Da turma';
$string['filterteacher'] =
    'Do professor';
$string['fixandresend'] =
    'Ajustar e enviar de novo';
$string['galleryareatoolarge'] =
    'As fotografias ultrapassam o limite combinado de armazenamento da galeria de {$a}.';
$string['gallerysettings'] = 'Configurações da galeria';
$string['imagealt'] = 'Fotografia {$a->number} da galeria {$a->gallery}';
$string['imagedimensionstoolarge'] =
    'A fotografia "{$a->filename}" ultrapassa o limite de {$a->maxdimension} pixels por lado ou {$a->maxmegapixels} megapixels.';
$string['imageposition'] =
    'Fotografia {$a->current} de {$a->total}';
$string['imageprocessingunavailable'] =
    'O servidor não consegue processar com segurança o formato da imagem "{$a}".';
$string['images'] = 'Fotografias';
$string['images_help'] =
    'Envie fotografias estáticas JPEG, PNG ou WebP. A galeria pode conter até 100 fotografias, incluindo a imagem em destaque, com limite de 10 MB por arquivo e 200 MB no total. Gerencie a ordem de exibição em “Gerenciar galeria”.';
$string['imagetoolarge'] =
    'A fotografia "{$a}" ultrapassa o tamanho permitido por arquivo.';
$string['imagetotalpixelstoolarge'] =
    'As fotografias selecionadas ultrapassam o limite combinado de {$a} megapixels decodificados.';
$string['importpending'] =
    '{$a} arquivo(s) ZIP aguardando para serem adicionados a esta galeria.';
$string['importqueued'] =
    'As fotos do arquivo ZIP estão sendo adicionadas em segundo plano. Você receberá uma notificação quando estiverem prontas.';
$string['importseparator'] = 'OU';
$string['importzip'] = 'Importar pasta compactada';
$string['importzip_help'] =
    'Compacte fotografias estáticas JPEG, PNG ou WebP em um arquivo ZIP. Depois de salvar, as fotos são conferidas e adicionadas em segundo plano, e você recebe uma notificação quando estiverem prontas. O ZIP é apagado em seguida.';
$string['invalidimage'] =
    'O arquivo "{$a}" não é uma fotografia estática JPEG, PNG ou WebP válida.';
$string['invalidmaxpersubmitter'] =
    'Escolha entre 1 e 3 fotos por aluno.';
$string['invalidsubmission'] =
    'Esta foto não pertence a esta galeria.';
$string['invalidsubmissiongroup'] =
    'Escolha um dos seus grupos para esta foto.';
$string['invalidtargetposition'] =
    'Informe uma posição entre {$a->minimum} e {$a->maximum}.';
$string['invalidzip'] =
    'O arquivo enviado não é um ZIP válido.';
$string['invalidzipimage'] =
    'O arquivo "{$a}" possui uma extensão de imagem, mas seu conteúdo não é uma fotografia válida.';
$string['lightboxtitle'] = 'Visualização da fotografia';
$string['managephotos'] = 'Gerenciar fotos';
$string['managephotosintro'] =
    'Adicione novas fotografias, remova imagens existentes ou importe uma pasta compactada. Para enviar várias imagens simultaneamente, selecione os arquivos no computador e arraste todos para o campo de fotografias.';
$string['managephotosnotice'] =
    'As fotografias removidas deste gerenciador serão excluídas da galeria depois que você salvar as alterações.';
$string['managephotostitle'] =
    'Gerenciar fotos: {$a}';
$string['maxpersubmitter'] =
    'Fotos por aluno';
$string['maxpersubmitter_help'] =
    'Número máximo de fotos que cada aluno pode ter na galeria, contando as que aguardam aprovação. Esse limite é separado do limite das fotos do professor.';
$string['mediaconflict'] =
    'A fotografia foi substituída enquanto estava sendo processada. Nenhuma alteração foi feita.';
$string['medialockfailed'] =
    'A galeria está sendo atualizada por outro processo. Aguarde e tente novamente.';
$string['mediaretry'] =
    'Algumas fotos não puderam ser processadas e serão tentadas de novo mais tarde.';
$string['messagedownloadfailedbody'] =
    'Não foi possível preparar o arquivo ZIP de {$a->gallery} ({$a->course}): {$a->error} {$a->url}';
$string['messagedownloadfailedsubject'] =
    'Não foi possível preparar seu download de {$a->gallery}';
$string['messagedownloadreadybody'] =
    'O arquivo ZIP de {$a->gallery} ({$a->course}) está pronto. Ele fica disponível por um dia: {$a->url}';
$string['messagedownloadreadysubject'] =
    'Seu download de {$a->gallery} está pronto';
$string['messageimportdonebody'] =
    '{$a->count} foto(s) do seu arquivo ZIP foram adicionadas em {$a->gallery} ({$a->course}): {$a->url}';
$string['messageimportdonesubject'] =
    'Fotos adicionadas em {$a->gallery}';
$string['messageimportfailedbody'] =
    'Nenhuma foto do seu arquivo ZIP foi adicionada em {$a->gallery} ({$a->course}): {$a->error} {$a->url}';
$string['messageimportfailedsubject'] =
    'Não foi possível importar o arquivo ZIP de {$a->gallery}';
$string['messageprovider:download'] =
    'Seu download da galeria está pronto';
$string['messageprovider:import'] =
    'Fotos de um arquivo ZIP foram adicionadas a uma galeria';
$string['messageprovider:submissionapproved'] =
    'Sua foto foi aprovada';
$string['messageprovider:submissionpending'] =
    'Foto de aluno aguardando aprovação';
$string['messageprovider:submissionreturned'] =
    'Sua foto foi devolvida com um comentário';
$string['messagesubmissionapprovedbody'] =
    'Sua foto em "{$a->gallery}" ({$a->course}) já aparece para a turma.

Ver a galeria: {$a->url}';
$string['messagesubmissionapprovedsubject'] =
    'Sua foto em {$a->gallery} foi aprovada';
$string['messagesubmissionpendingbody'] =
    '{$a->author} enviou uma foto para "{$a->gallery}" ({$a->course}). Ela aguarda a sua aprovação.

Revisar: {$a->url}';
$string['messagesubmissionpendingsubject'] =
    'Nova foto para revisar em {$a->gallery}';
$string['messagesubmissionreturnedbody'] =
    'Um professor devolveu sua foto em "{$a->gallery}" ({$a->course}) com este comentário:

{$a->feedback}

Ajuste e envie de novo: {$a->url}';
$string['messagesubmissionreturnedsubject'] =
    'Sua foto em {$a->gallery} precisa de um ajuste';
$string['metadataconflict'] =
    'A galeria foi alterada enquanto esta página estava aberta. Suas alterações não foram salvas. Revise os valores atuais e tente novamente.';
$string['metadataintro'] =
    'Adicione uma legenda, um texto alternativo para pessoas que utilizam leitores de tela e defina a ordem de exibição. A imagem em destaque permanece sempre em primeiro lugar.';
$string['metadatalockfailed'] =
    'A galeria está sendo alterada por outra solicitação. Aguarde um momento e tente novamente.';
$string['metadataupdated'] =
    'As legendas e os textos alternativos foram atualizados.';
$string['metadatavaluetoolong'] =
    'Este metadado não pode conter mais de {$a} caracteres.';
$string['missingalttext'] =
    'Sem descrição para leitores de tela';
$string['moderationstatus'] =
    'Situação das fotos';
$string['modulename'] = 'Galeria de fotos';
$string['modulename_help'] =
    '<h4>Principais recursos</h4>
    <p>Permite enviar várias fotografias, destacar uma imagem principal e apresentá-las em mosaico, grade e visualização ampliada.</p>

    <h4>Formas de utilização</h4>
    <p>A galeria pode ser utilizada para registros de eventos, apresentações institucionais, destaques, avisos visuais e conteúdos educacionais.</p>';
$string['modulename_summary'] =
    'Exibe fotografias em um mosaico na página do curso e em uma galeria completa com visualização ampliada.';
$string['modulename_tip'] =
    'Adicione textos alternativos objetivos e legendas úteis para tornar a galeria mais acessível.';
$string['modulenameplural'] = 'Galerias de fotos';
$string['movephoto'] =
    'Mover {$a}';
$string['movephotodown'] =
    '↓ Descer';
$string['movephotonumber'] =
    'Mover a foto {$a} para esta posição';
$string['movephotoup'] =
    '↑ Subir';
$string['movetoposition'] =
    'Mover';
$string['nextimage'] = 'Próxima fotografia';
$string['noautocompletioninline'] =
    'A conclusão baseada na visualização não pode ser usada porque esta atividade exibe as fotografias diretamente na página do curso.';
$string['nogroupforsubmission'] =
    'Esta galeria mostra as fotos por grupo. Você ainda não está em um grupo, então não pode adicionar uma foto. Peça ao professor para incluir você em um grupo.';
$string['noimages'] = 'Nenhuma fotografia foi adicionada a esta galeria.';
$string['noimagesyetsubmit'] =
    'Ainda não há fotos. Seja o primeiro a enviar a sua.';
$string['nopendingphotos'] =
    'Nenhuma foto aguardando aprovação.';
$string['nophotosmetadata'] =
    'A galeria ainda não possui fotografias para editar.';
$string['nopublishedphotos'] =
    'Nenhuma foto de aluno foi publicada ainda.';
$string['noreturnedphotos'] =
    'Nenhuma foto aguardando ajuste dos alunos.';
$string['opengallery'] =
    'Abrir galeria';
$string['orderhelp'] =
    'Arraste as fotos para a ordem que preferir. Cada mudança é salva na hora. Pelo teclado, vá até uma foto e aperte Enter para escolher o novo lugar.';
$string['ordernotenough'] =
    'Adicione pelo menos duas fotos para mudar a ordem.';
$string['ordersaved'] =
    'Nova ordem salva.';
$string['pendingcount'] =
    '{$a} pendentes';
$string['pendingtab'] =
    'Pendentes ({$a})';
$string['photoalttext'] =
    'Texto alternativo';
$string['photoalttext_help'] =
    'Descreva de forma objetiva o conteúdo visual da fotografia para pessoas que utilizam leitores de tela. Não repita expressões como “imagem de” ou “foto de”, salvo quando forem necessárias ao contexto.';
$string['photocaption'] =
    'Legenda';
$string['photocaption_help'] =
    'Texto visível que identifica ou contextualiza a fotografia. A legenda poderá ser exibida abaixo da imagem ou no visualizador ampliado.';
$string['photogallery:addinstance'] = 'Adicionar uma nova galeria de fotos';
$string['photogallery:downloadall'] =
    'Baixar todas as fotos em um arquivo ZIP';
$string['photogallery:manage'] = 'Administrar as fotografias da galeria';
$string['photogallery:moderate'] =
    'Aprovar e apagar fotos enviadas pelos alunos';
$string['photogallery:submit'] =
    'Enviar as próprias fotos para uma galeria compartilhada';
$string['photogallery:view'] = 'Visualizar a galeria de fotos';
$string['photogalleryname'] = 'Nome da galeria';
$string['photogalleryname_help'] =
    'Informe um nome que identifique o evento, curso ou conjunto de fotografias.';
$string['photoitem'] =
    'Fotografia {$a}';
$string['photoorder'] =
    'Ordem da fotografia';
$string['photoordertab'] =
    'Ordem';
$string['photoorderupdated'] =
    'A ordem das fotografias foi atualizada.';
$string['photoreturned'] =
    'A foto foi devolvida ao aluno.';
$string['photosapproved'] =
    'Fotos aprovadas: {$a}.';
$string['photosimported'] =
    '{$a} fotografias foram importadas do arquivo ZIP.';
$string['photostrip'] =
    'Todas as fotos';
$string['photosupdated'] =
    'As fotografias da galeria foram atualizadas.';
$string['photounavailable'] =
    'Esta foto não está disponível no momento.';
$string['pluginadministration'] = 'Administração da galeria de fotos';
$string['pluginname'] = 'Galeria de fotos';
$string['previewcount'] = 'Fotos exibidas no mosaico';
$string['previewcount_help'] =
    'Define quantas fotografias serão apresentadas diretamente na página do curso ou na página inicial. Todas as demais fotografias continuarão disponíveis na página completa da galeria.';
$string['previewphotos'] = '{$a} fotografias';
$string['previousimage'] = 'Fotografia anterior';
$string['privacy:metadata:core_files'] =
    'As fotos enviadas pelos alunos são guardadas no sistema de arquivos do Moodle. As fotos do professor são conteúdo do curso e não são associadas a um usuário.';
$string['privacy:metadata:photogallery_submission'] =
    'Fotos que os alunos enviam para uma galeria, com o texto delas.';
$string['privacy:metadata:photogallery_submission:alttext'] =
    'A descrição da foto para leitores de tela.';
$string['privacy:metadata:photogallery_submission:caption'] =
    'O texto escrito pelo aluno.';
$string['privacy:metadata:photogallery_submission:feedback'] =
    'O comentário que um professor escreveu ao devolver a foto ao autor.';
$string['privacy:metadata:photogallery_submission:groupid'] =
    'O grupo com o qual a foto foi compartilhada.';
$string['privacy:metadata:photogallery_submission:status'] =
    'Se a foto está publicada ou aguardando aprovação.';
$string['privacy:metadata:photogallery_submission:timecreated'] =
    'Quando a foto foi enviada.';
$string['privacy:metadata:photogallery_submission:timemodified'] =
    'Quando a foto ou o texto foi alterado pela última vez.';
$string['privacy:metadata:photogallery_submission:userid'] =
    'O aluno que enviou a foto.';
$string['privacy:statuspending'] =
    'Aguardando aprovação';
$string['privacy:statuspublished'] =
    'Publicada';
$string['privacy:statusreturned'] =
    'Devolvida com comentário';
$string['privacy:submissionspath'] =
    'Minhas fotos';
$string['publishedtab'] =
    'Publicadas ({$a})';
$string['remainingphotos'] = '+{$a}';
$string['remainingphotosaccessible'] =
    'Mais {$a} fotografias estão disponíveis neste visualizador.';
$string['requireapproval'] =
    'Exigir aprovação do professor';
$string['requireapproval_help'] =
    'Quando ativado, as fotos dos alunos só aparecem para a turma depois que um professor aprova. Se o aluno alterar o texto ou trocar uma foto já aprovada, ela volta a ficar oculta até nova aprovação.';
$string['resetsubmissions'] =
    'Apagar fotos enviadas pelos alunos';
$string['returnedstatus'] =
    'Devolvida para ajuste';
$string['returnedtab'] =
    'Devolvidas ({$a})';
$string['returntoauthor'] =
    'Devolver ao aluno com um comentário';
$string['savemetadata'] =
    'Salvar legendas e acessibilidade';
$string['savephotos'] =
    'Salvar alterações nas fotos';
$string['sendagain'] =
    'Enviar de novo';
$string['sendback'] =
    'Devolver foto';
$string['studentphotoalt'] =
    'Foto de {$a}';
$string['submissionalttext'] =
    'Descrição para leitores de tela';
$string['submissionalttext_help'] =
    'Descreva o que a foto mostra para quem não pode vê-la, por exemplo "Três alunos plantando uma árvore na horta da escola". Leitores de tela leem este texto em voz alta.';
$string['submissionapprovalnotice'] =
    'Sua foto aparecerá para a turma depois que um professor aprovar.';
$string['submissioncaption'] =
    'Texto';
$string['submissioncaption_help'] =
    'Algumas palavras que aparecem com a sua foto, por exemplo quem está nela ou o que ela mostra. Até 500 caracteres.';
$string['submissionchanged'] =
    'Esta foto mudou depois que a página foi aberta. Confira de novo antes de decidir.';
$string['submissioncount'] =
    'Você enviou {$a->count} de {$a->max} fotos.';
$string['submissioncreated'] =
    'Sua foto foi adicionada à galeria.';
$string['submissiondeleted'] =
    'A foto foi apagada.';
$string['submissionlimitinfo'] =
    'Você pode enviar até {$a->max} fotos para esta galeria. Já enviou {$a->count}.';
$string['submissionlimitreached'] =
    'Você já enviou o número máximo de fotos permitido nesta galeria.';
$string['submissionpending'] =
    'Sua foto foi enviada. Ela aparecerá para a turma depois que um professor aprovar.';
$string['submissionphoto'] =
    'Foto';
$string['submissionphotorequired'] =
    'Envie exatamente uma foto.';
$string['submissionreapprovalnotice'] =
    'Se você trocar a foto ou alterar o texto, ela some para a turma até um professor aprovar de novo.';
$string['submissionresendapprovalnotice'] =
    'Quando você enviar de novo, um professor revisa a foto antes de a turma ver.';
$string['submissionresendnotice'] =
    'Quando você enviar de novo, a foto volta a aparecer para a turma.';
$string['submissionschangednotapproved'] =
    '{$a} foto(s) mudaram depois que a página foi aberta e não foram aprovadas. Confira de novo.';
$string['submissionsdisabled'] =
    'Esta galeria não aceita fotos dos alunos.';
$string['submissionssettings'] =
    'Contribuições dos alunos';
$string['submissionupdated'] =
    'Sua foto foi atualizada.';
$string['submissionupdatedpending'] =
    'Sua foto foi atualizada e aguarda nova aprovação.';
$string['submitphoto'] =
    'Enviar minha foto';
$string['targetposition'] =
    'Nova posição';
$string['targetposition_help'] =
    'Informe a posição em que a fotografia deve aparecer e clique em “Mover”. As demais fotografias serão reorganizadas automaticamente.';
$string['targetpositionforphoto'] =
    'Nova posição da foto {$a}';
$string['taskcleanupdownloads'] =
    'Apagar downloads antigos das galerias';
$string['taskgeneratepreviews'] = 'Gerar prévias da Galeria de fotos';
$string['teacherphotos'] =
    'Fotos do professor';
$string['thumbnailpending'] =
    'Miniatura em preparação';
$string['toomanyimages'] =
    'A galeria pode conter no máximo {$a} fotografias.';
$string['totalphotos'] = '{$a} fotografias';
$string['unpublishedmedia'] =
    '{$a} foto(s) estão ocultas na galeria até serem processadas. Fotos restauradas de um backup ou mantidas de uma versão antiga são limpas em segundo plano (é preciso o cron). Uma foto que não puder ser processada continua oculta: substitua-a nas configurações da atividade.';
$string['unreadystudentphotos'] =
    '{$a} foto(s) de alunos restaurada(s) de um backup está(ão) oculta(s) até ser(em) conferida(s) em segundo plano (isso precisa do cron). Uma foto que continua falhando fica oculta; o autor pode substituí-la.';
$string['viewmorephotos'] = 'Ver mais fotos';
$string['zipareatoolarge'] =
    'As fotografias importadas ultrapassariam o limite total de armazenamento da galeria de {$a}.';
$string['zipcaptionsfile'] =
    'legendas.csv';
$string['zipcolumnalttext'] =
    'Texto alternativo';
$string['zipcolumnauthor'] =
    'Autor';
$string['zipcolumncaption'] =
    'Legenda';
$string['zipcolumnfile'] =
    'Arquivo';
$string['zipcompressionratio'] =
    'A entrada compactada "{$a}" possui uma taxa de compressão insegura.';
$string['zipcreatefailed'] =
    'Não foi possível criar o arquivo ZIP. Tente de novo mais tarde.';
$string['zipfolderclass'] =
    'turma';
$string['zipfolderteacher'] =
    'professor';
$string['zipimagetoolarge'] =
    'A fotografia "{$a}" ultrapassa o limite permitido por arquivo.';
$string['zipinvalidpath'] =
    'A entrada "{$a}" do arquivo ZIP possui um caminho inválido ou inseguro.';
$string['zipnoimages'] =
    'O arquivo ZIP não contém fotografias compatíveis.';
$string['zipnothing'] =
    'Ainda não há fotos para baixar.';
$string['ziptoolarge'] =
    'Esta galeria é grande demais para baixar em um arquivo só (limite de {$a->files} fotos ou {$a->size}). Escolha um grupo ou fale com o administrador do site.';
$string['ziptoomanyentries'] =
    'O arquivo ZIP contém mais de {$a} entradas.';
