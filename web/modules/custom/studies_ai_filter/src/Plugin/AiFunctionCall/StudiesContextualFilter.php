<?php

namespace Drupal\studies_ai_filter\Plugin\AiFunctionCall;

use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Base\FunctionCallBase;
use Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface;
use Drupal\ai\Service\FunctionCalling\FunctionCallInterface;
use Drupal\ai\Utility\ContextDefinitionNormalizer;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\views\Views;

/**
 * AI function call plugin for contextual studies filtering.
 */
#[FunctionCall(
  id: 'studies:contextual_filter',
  function_name: 'studies_contextual_filter',
  name: 'Studies Contextual Filter',
  description: 'Filters and redirects to studies based on contextual input. Use this when users ask about finding specific studies, research, or clinical trials.',
  context_definitions: [
    'search_text' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Search Text'),
      required: FALSE,
      description: new TranslatableMarkup('General search terms for fulltext search.')
    ),
    'status' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Study Status'),
      required: FALSE,
      description: new TranslatableMarkup('Study status filter.'),
      constraints: [
        'Choice' => [
          'choices' => [
            'Planned',
            'Ongoing',
            'Finalised',
            'Discontinued',
            'Cancelled',
          ],
        ],
      ],
    ),
    'countries' => new ContextDefinition(
      data_type: 'list',
      label: new TranslatableMarkup('Countries'),
      required: FALSE,
      description: new TranslatableMarkup('Country filters for study locations. Provide the term entity ID.')
    ),
    'study_type' => new ContextDefinition(
      data_type: 'list',
      label: new TranslatableMarkup('Study Type'),
      required: FALSE,
      description: new TranslatableMarkup('Study type filters. Provide the term entity ID.')
    ),
    'topic' => new ContextDefinition(
      data_type: 'list',
      label: new TranslatableMarkup('Study Topic'),
      required: FALSE,
      description: new TranslatableMarkup('Study topic filters. Provide the term entity ID.')
    ),
    'atc_code' => new ContextDefinition(
      data_type: 'list',
      label: new TranslatableMarkup('ATC Code'),
      required: FALSE,
      description: new TranslatableMarkup('ATC (Anatomical Therapeutic Chemical) code filters. Provide the term entity ID.')
    ),
    'substance_inn' => new ContextDefinition(
      data_type: 'list',
      label: new TranslatableMarkup('Substance (INN)'),
      required: FALSE,
      description: new TranslatableMarkup('International Nonproprietary Name (INN) substance filters. Provide the term entity ID.')
    ),
    'medicine_name' => new ContextDefinition(
      data_type: 'list',
      label: new TranslatableMarkup('Medicine Name'),
      required: FALSE,
      description: new TranslatableMarkup('Name of medicine filters. Provide the term entity ID.')
    ),
    'medical_condition' => new ContextDefinition(
      data_type: 'list',
      label: new TranslatableMarkup('Medical Condition'),
      required: FALSE,
      description: new TranslatableMarkup('Medical condition filters. Provide the term entity ID.')
    ),
    'age_groups' => new ContextDefinition(
      data_type: 'list',
      label: new TranslatableMarkup('Age Groups'),
      required: FALSE,
      description: new TranslatableMarkup('Population age group filters. Provide the term entity ID.')
    ),
  ]
)]
class StudiesContextualFilter extends FunctionCallBase implements ExecutableFunctionCallInterface {

  /**
   * The redirect URL.
   *
   * @var string|null
   */
  protected ?string $redirectUrl = NULL;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): FunctionCallInterface|static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      new ContextDefinitionNormalizer(),
    );
  }

  /**
   * Gets the redirect URL.
   *
   * @return string|null
   *   The redirect URL or NULL if not set.
   */
  public function getRedirectUrl(): ?string {
    return $this->redirectUrl;
  }

  /**
   * {@inheritdoc}
   */
  public function execute() {
    // Build query parameters based on the filter mapping from the view.
    $query_params = [];

    // Map context values to the exposed filter identifiers from the studies view.
    $filter_mapping = [
      'search_text' => 'search_api_fulltext',
      'status' => 'status',
      'countries' => 'study_countries',
      'study_type' => 'type',
      'topic' => 'topic',
      'atc_code' => 'atc',
      'substance_inn' => 'inn',
      'medicine_name' => 'name_of_medicine',
      'medical_condition' => 'medical_condition',
      'age_groups' => 'population_age_groups',
    ];

    foreach ($filter_mapping as $context_key => $filter_id) {
      $value = $this->getContextValue($context_key);
      if (!empty($value)) {
        // Handle array values (for multiple selection filters).
        if (is_array($value)) {
          if (count($value) === 1) {
            $query_params[$filter_id] = reset($value);
          }
          else {
            $query_params[$filter_id] = $value;
          }
        }
        else {
          $query_params[$filter_id] = $value;
        }
      }
    }

    // Create URL to studies page with filter parameters.
    $url = Url::fromRoute('view.studies.page_1', [], [
      'query' => $query_params,
      'absolute' => TRUE,
    ]);

    // Set the redirect URL property.
    $this->redirectUrl = $url->toString();

    // Execute the view to get the count of results.
    $view = Views::getView('studies');
    if ($view) {
      $view->setDisplay('page_1');

      // Set the exposed filters on the view.
      $view->setExposedInput($query_params);

      // Execute the view.
      $view->execute();

      // Get the total count of results.
      $count = $view->total_rows ?? count($view->result);

      // Set readable output with count.
      $this->setOutput("Found {$count} studies matching your criteria.");
    }
    else {
      $this->setOutput('Error: Could not load studies view.');
    }
  }

  /**
   * {@inheritdoc}
   */
  public function getReadableOutput(): string {
    return $this->stringOutput;
  }

  /**
   * {@inheritdoc}
   */
  public function setOutput(string $output): void {
    $this->stringOutput = $output;
  }

}
