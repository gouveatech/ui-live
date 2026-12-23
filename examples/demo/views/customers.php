<?php

declare(strict_types=1);

/** @var GouveaTech\Mvc\View\RenderContext $context */
$page = $context->get('page');
if (!$page instanceof GouveaTech\UiLive\Demo\Page) {
    throw new LogicException('The view needs a Page.');
}
?>
<section class="gt-stack" aria-labelledby="titulo">
  <h1 id="titulo">Clientes</h1>
  <div class="demo-search" data-gt-controller="search" data-gt-frame-target="customers"><?= $page->block('search') ?></div>
  <?= $page->block('customers') ?>
</section>
