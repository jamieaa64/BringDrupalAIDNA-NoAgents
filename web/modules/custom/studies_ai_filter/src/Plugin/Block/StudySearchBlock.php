<?php

namespace Drupal\studies_ai_filter\Plugin\Block;

use Drupal\Core\Block\BlockBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\ai_agents\PluginManager\AiAgentManager;
use Drupal\Core\Session\SessionManagerInterface;
use Drupal\Core\TempStore\PrivateTempStoreFactory;

/**
 * Provides a Study Search block.
 *
 * @Block(
 *   id = "study_search_block",
 *   admin_label = @Translation("Study Search"),
 *   category = @Translation("AI")
 * )
 */
class StudySearchBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * The AI agent manager.
   *
   * @var \Drupal\ai_agents\PluginManager\AiAgentManager
   */
  protected $agentManager;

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
   * Constructs a new StudySearchBlock instance.
   *
   * @param array $configuration
   *   The plugin configuration.
   * @param string $plugin_id
   *   The plugin ID.
   * @param mixed $plugin_definition
   *   The plugin definition.
   * @param \Drupal\ai_agents\PluginManager\AiAgentManager $agent_manager
   *   The AI agent manager.
   * @param \Drupal\Core\Session\SessionManagerInterface $session_manager
   *   The session manager.
   * @param \Drupal\Core\TempStore\PrivateTempStoreFactory $temp_store_factory
   *   The private temp store factory.
   */
  public function __construct(array $configuration, $plugin_id, $plugin_definition, AiAgentManager $agent_manager, SessionManagerInterface $session_manager, PrivateTempStoreFactory $temp_store_factory) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->agentManager = $agent_manager;
    $this->sessionManager = $session_manager;
    $this->tempStoreFactory = $temp_store_factory;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('plugin.manager.ai_agents'),
      $container->get('session_manager'),
      $container->get('tempstore.private')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function build() {
    $form = \Drupal::formBuilder()->getForm('Drupal\studies_ai_filter\Form\StudySearchForm');
    
    return [
      'form' => $form,
      '#cache' => [
        'max-age' => 0,
      ],
    ];
  }

}