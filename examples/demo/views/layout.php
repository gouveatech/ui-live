<?php

declare(strict_types=1);

/** @var GouveaTech\Mvc\View\RenderContext $context */
$page = $context->get('page');
if (!$page instanceof GouveaTech\UiLive\Demo\Page) {
    throw new LogicException('The layout needs a Page.');
}
$navigation = $page->navigation();
?><!DOCTYPE html>
<html lang="pt-BR"<?= $page->scope->rootAttributes()->render() ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<link rel="icon" href="data:,">
<title><?= $context->text($page->title) ?> · <?= $context->text($page->tenantName()) ?></title>
<?= $page->scope->colorSchemeMeta()->toString() ?>
<?= $page->head->toString() ?>
</head>
<body>
<a class="gt-skip-link" href="#conteudo">Pular para o conteúdo</a>
<header class="gt-header demo-header">
  <div class="gt-container gt-header__inner demo-header__inner">
    <p class="demo-brand"><a href="/"><?= $context->text($page->tenantName()) ?></a><span class="demo-brand__tag">GouveaTech UI Live · dados fictícios</span></p>
    <?php if ($navigation !== []): ?>
      <?= $page->ui('navigation', ['label' => 'Seções', 'items' => $navigation]) ?>
    <?php endif; ?>
    <div class="demo-account"><?= $page->themeForm->toString() ?></div>
  </div>
</header>
<main id="conteudo" class="gt-container demo-main" tabindex="-1">
  <?= $context->content() ?>
</main>
<footer class="gt-footer demo-footer">
  <div class="gt-container"><p>Demonstração do pacote gouveatech/ui-live. Empresas, pessoas e pedidos são fictícios.</p></div>
</footer>
</body>
</html>
