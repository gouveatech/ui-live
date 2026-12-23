<?php

declare(strict_types=1);

/** @var GouveaTech\Mvc\View\RenderContext $context */
$page = $context->get('page');
if (!$page instanceof GouveaTech\UiLive\Demo\Page) {
    throw new LogicException('The view needs a Page.');
}
?>
<div class="gt-stack">
  <div class="demo-toolbar">
    <h1 id="titulo">Painel</h1>
    <div class="demo-toolbar__actions"><?= $page->block('roleBadge') ?><?= $page->block('role') ?></div>
  </div>
  <?= $page->block('notice') ?>
  <div class="demo-dashboard">
    <?= $page->ui('card', ['title' => 'Contador reativo', 'tag' => 'section', 'headingLevel' => 2], ['content' => GouveaTech\Ui\Html\TrustedHtml::fromTrustedSource($page->block('counter'))]) ?>
    <?= $page->ui('card', ['title' => 'Indicadores', 'tag' => 'section', 'headingLevel' => 2], ['content' => GouveaTech\Ui\Html\TrustedHtml::fromTrustedSource($page->block('panel'))]) ?>
    <?= $page->ui('card', ['title' => 'Aprovação de pedidos (protegida)', 'tag' => 'section', 'headingLevel' => 2], ['content' => GouveaTech\Ui\Html\TrustedHtml::fromTrustedSource(
        '<p class="demo-muted">Só o papel Gestão pode aprovar. A autorização é conferida no servidor a cada ação.</p>' . $page->block('approvals'),
    )]) ?>
  </div>
</div>
