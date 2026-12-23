<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Demo;

use GouveaTech\FormBuilder\Definition\Form;
use GouveaTech\FormBuilder\Definition\FormDefinition;
use GouveaTech\FormBuilder\Field;

/** Form Builder definitions of the demo (published gouveatech/form-builder; validated on the server). */
final class Forms
{
    private function __construct()
    {
    }

    /** GET search: works as a plain form without JavaScript; the runtime swaps only the results frame. */
    public static function search(string $action, string $term): FormDefinition
    {
        return Form::get('busca')
            ->action($action)
            ->add(Field::text('q')->label('Pesquisar por nome ou segmento')->initial($term)->maxLength(80)->columns(9))
            ->submit('pesquisar', 'Pesquisar')
            ->build();
    }

    public static function contact(string $action): FormDefinition
    {
        return Form::post('contato')
            ->title('Fale com a equipe fictícia')
            ->description('Os dados ficam só nesta sessão de demonstração e nada é enviado.')
            ->action($action)
            ->add(
                Field::text('name')->label('Nome')->required()->minLength(2)->maxLength(80)->autocomplete('name')->columns(6),
                Field::email('email')->label('E-mail')->required()->maxLength(160)->autocomplete('email')->columns(6),
                Field::select('subject', ['suporte' => 'Suporte', 'comercial' => 'Comercial', 'financeiro' => 'Financeiro'])->label('Assunto')->required()->columns(6),
                Field::textarea('message')->label('Mensagem')->required()->minLength(10)->maxLength(1000)->rows(4),
            )
            ->submit('enviar', 'Enviar mensagem')
            ->build();
    }

    public static function theme(string $action, string $current, string $returnPath): FormDefinition
    {
        return Form::post('tema')
            ->action($action)
            ->add(Field::hidden('return')->initial($returnPath)->maxLength(200))
            ->add(Field::select('theme', DemoApp::THEMES)->label('Tema')->initial($current))
            ->submit('aplicar', 'Aplicar tema')
            ->build();
    }

    public static function role(string $action, string $current): FormDefinition
    {
        return Form::post('papel')
            ->action($action)
            ->add(Field::select('role', DemoApp::ROLES)->label('Papel nesta sessão')->initial($current))
            ->submit('trocar', 'Trocar papel')
            ->build();
    }
}
