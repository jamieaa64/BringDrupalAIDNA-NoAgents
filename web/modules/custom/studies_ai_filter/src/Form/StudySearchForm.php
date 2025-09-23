<?php

namespace Drupal\studies_ai_filter\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Session\SessionManagerInterface;
use Drupal\Core\TempStore\PrivateTempStoreFactory;
use Drupal\ai_agents\PluginManager\AiAgentManager;
use Drupal\ai_agents\Task\Task;
use Drupal\ai\AiProviderPluginManager;
use Drupal\ai_agents\PluginInterfaces\AiAgentInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Core\Url;

/**
 * Provides a study search form.
 */
class StudySearchForm extends FormBase {

  /**
   * The AI agent manager.
   *
   * @var \Drupal\ai_agents\PluginManager\AiAgentManager
   */
  protected $agentManager;

  /**
   * The AI provider manager.
   *
   * @var \Drupal\ai\AiProviderPluginManager
   */
  protected $aiProvider;

  /**
   * The session manager.
   *
   * @var \Drupal\Core\Session\SessionManagerInterface
   */
  protected $sessionManager;

  /**
   * The private temp store factory.
   *
   * @var \Drupal\Core\TempStore\PrivateTempStoreFactory
   */
  protected $tempStoreFactory;

  /**
   * Constructs a new StudySearchForm object.
   *
   * @param \Drupal\ai_agents\PluginManager\AiAgentManager $agent_manager
   *   The AI agent manager.
   * @param \Drupal\ai\AiProviderPluginManager $ai_provider
   *   The AI provider manager.
   * @param \Drupal\Core\Session\SessionManagerInterface $session_manager
   *   The session manager.
   * @param \Drupal\Core\TempStore\PrivateTempStoreFactory $temp_store_factory
   *   The private temp store factory.
   */
  public function __construct(AiAgentManager $agent_manager, AiProviderPluginManager $ai_provider, SessionManagerInterface $session_manager, PrivateTempStoreFactory $temp_store_factory) {
    $this->agentManager = $agent_manager;
    $this->aiProvider = $ai_provider;
    $this->sessionManager = $session_manager;
    $this->tempStoreFactory = $temp_store_factory;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('plugin.manager.ai_agents'),
      $container->get('ai.provider'),
      $container->get('session_manager'),
      $container->get('tempstore.private')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'study_search_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $form['search_query'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Search for Studies'),
      '#description' => $this->t('Describe what studies you are looking for. For example: "Show me ongoing cancer studies in Germany" or "Find pediatric diabetes trials"'),
      '#rows' => 3,
      '#required' => FALSE,
      '#attributes' => [
        'placeholder' => $this->t('Enter your search query here...'),
      ],
    ];

    // Show search results if available.
    $temp_store = $this->tempStoreFactory->get('studies_ai_filter');
    $results = $temp_store->get('search_results');
    
    if ($results) {
      $form['results'] = [
        '#type' => 'markup',
        '#markup' => '<div class="alert alert-info study-search-results">' . $results . '</div>',
        '#weight' => -10,
      ];
    }

    $form['actions'] = [
      '#type' => 'actions',
    ];

    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Search Studies'),
      '#attributes' => [
        'class' => ['btn', 'btn-primary'],
      ],
    ];

    // Show clear history button if we have results.
    if ($results) {
      $form['actions']['clear'] = [
        '#type' => 'submit',
        '#value' => $this->t('Clear History'),
        '#submit' => ['::clearHistory'],
        '#attributes' => [
          'class' => ['btn', 'btn-secondary'],
        ],
        '#weight' => 10,
      ];
    }

    $form['#attached']['library'][] = 'studies_ai_filter/study-search';

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    // Only validate query if this is a search submit (not clear history).
    $triggering_element = $form_state->getTriggeringElement();
    if ($triggering_element && $triggering_element['#value'] == $this->t('Search Studies')) {
      $query = trim($form_state->getValue('search_query'));
      if (empty($query)) {
        $form_state->setErrorByName('search_query', $this->t('Please enter a search query.'));
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $query = trim($form_state->getValue('search_query'));

    try {
      // Get AI provider defaults for chat with tools.
      $defaults = $this->aiProvider->getDefaultProviderForOperationType('chat_with_tools');
      if (empty($defaults['provider_id']) || empty($defaults['model_id'])) {
        throw new \Exception("No AI provider is configured for 'Chat with Tools/Function Calling'. Please configure in the AI default settings");
      }

      // Create and configure the agent.
      $agent = $this->agentManager->createInstance('study_search_controller');
      
      // Create task with the user's query.
      $task = new Task($query);
      
      // Configure the agent.
      $agent->setTask($task);
      $agent->setAiProvider($this->aiProvider->createInstance($defaults['provider_id']));
      $agent->setModelName($defaults['model_id']);
      $agent->setAiConfiguration([]);
      $agent->setCreateDirectly(TRUE);
      
      // Determine how to solve the task.
      $solvability = $agent->determineSolvability();
      $textual_result = '';
      
      if ($solvability == AiAgentInterface::JOB_SHOULD_ANSWER_QUESTION) {
        $textual_result = $agent->answerQuestion();
      }
      elseif ($solvability == AiAgentInterface::JOB_SOLVABLE) {
        $textual_result = $agent->solve();
      }
      else {
        $textual_result = 'I am not able to solve this task.';
      }

      // Get tool results to find redirect URLs.
      $redirect_url = NULL;
      if (method_exists($agent, 'getToolResults')) {
        $tool_results = $agent->getToolResults();
        
        foreach ($tool_results as $tool_result) {
          if ($tool_result->getPluginId() === 'studies:contextual_filter') {
            // Get the redirect URL from the contextual filter call.
            if (method_exists($tool_result, 'getRedirectUrl')) {
              $redirect_url = $tool_result->getRedirectUrl();
            }
          }
        }
      }

      // Store results in temp store for display.
      $temp_store = $this->tempStoreFactory->get('studies_ai_filter');
      if (!empty($textual_result)) {
        $temp_store->set('search_results', $textual_result);
      }

      // Handle redirect if we have a URL.
      if (!empty($redirect_url)) {
        // Set redirect on form state.
        $form_state->setRedirectUrl(Url::fromUri($redirect_url));
        return;
      }
      
      // If no redirect, rebuild form to show results.
      $form_state->setRebuild(TRUE);

    } catch (\Exception $e) {
      \Drupal::logger('studies_ai_filter')->error('Error executing study search: @message', ['@message' => $e->getMessage()]);
      $this->messenger()->addError($this->t('An error occurred while searching. Please try again.'));
    }
  }

  /**
   * Submit handler for the clear history button.
   *
   * @param array $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function clearHistory(array &$form, FormStateInterface $form_state) {
    // Clear all search-related items from temp store.
    $temp_store = $this->tempStoreFactory->get('studies_ai_filter');
    $temp_store->delete('search_results');
    $temp_store->delete('redirect_url');
    
    $this->messenger()->addMessage($this->t('Search history cleared.'));
    
    // Rebuild the form to remove the results display.
    $form_state->setRebuild(TRUE);
  }

}