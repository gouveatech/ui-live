<?php

declare(strict_types=1);

/** @var GouveaTech\Mvc\View\RenderContext $context */
$page = $context->get('page');
if (!$page instanceof GouveaTech\UiLive\Demo\Page) {
    throw new LogicException('The view needs a Page.');
}
?>
<section class="gt-stack" aria-labelledby="titulo">
  <h1 id="titulo">Reatividade com PHP como fonte de verdade</h1>
  <p>Cada região desta demonstração é HTML gerado no servidor. Com JavaScript, o runtime de UI Live troca só a parte que mudou; sem JavaScript, os mesmos links e formulários funcionam como navegação comum.</p>
  <ul class="demo-tenants" role="list">
    <?php foreach (GouveaTech\UiLive\Demo\Catalog::TENANTS as $slug => $tenant): ?>
      <li><?= $page->ui('card', ['title' => $tenant['name'], 'tag' => 'section'], [
          'content' => GouveaTech\Ui\Html\TrustedHtml::join(
              GouveaTech\Ui\Html\TrustedHtml::fromTrustedSource('<p>' . $context->text('Tema próprio, clientes e pedidos isolados de ' . $tenant['city'] . '.') . '</p>'),
              $page->scope->render('link', ['href' => '/t/' . $slug, 'label' => 'Abrir painel', 'variant' => 'button']),
          ),
      ]) ?></li>
    <?php endforeach; ?>
  </ul>
</section>
