<?php

declare(strict_types=1);

/** @var GouveaTech\Mvc\View\RenderContext $context */
$page = $context->get('page');
if (!$page instanceof GouveaTech\UiLive\Demo\Page) {
    throw new LogicException('The view needs a Page.');
}
?>
<section class="gt-stack" aria-labelledby="titulo">
  <h1 id="titulo">Laboratório</h1>
  <p class="demo-muted">Página de testes automatizados: fragmento hostil, saída do frame, falha simulada e controlador de prova.</p>
  <?= $page->block('lab') ?>
  <div class="demo-probe" data-gt-controller="probe" data-testid="probe">
    <button type="button" class="gt-button gt-button--secondary" data-gt-action="click->probe#hit" data-testid="probe-hit">Contar clique</button>
    <output data-gt-target="probe.count" data-testid="probe-count">0</output>
  </div>
  <?= $context->component('live', ['component' => 'demo.counter', 'props' => ['start' => 3], 'id' => 'lab-counter']) ?>
</section>
