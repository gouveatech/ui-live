<?php

declare(strict_types=1);

/** @var GouveaTech\Mvc\View\RenderContext $context */
$page = $context->get('page');
if (!$page instanceof GouveaTech\UiLive\Demo\Page) {
    throw new LogicException('The view needs a Page.');
}
?>
<section class="gt-stack demo-narrow" aria-labelledby="titulo">
  <h1 id="titulo"><?= $context->text($page->title) ?></h1>
  <p><?= $page->block('message') ?></p>
  <p><?= $page->ui('link', ['href' => '/', 'label' => 'Voltar ao início']) ?></p>
</section>
