<?php

declare(strict_types=1);

namespace Drupal\study_importer\Commands;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Drush commands for importing study data.
 */
final class StudyImporterCommands extends DrushCommands {

  /**
   * The entity type manager.
   */
  private EntityTypeManagerInterface $entityTypeManager;

  /**
   * The logger channel factory.
   */
  private LoggerChannelFactoryInterface $loggerFactory;

  /**
   * Constructs a StudyImporterCommands object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $loggerFactory
   *   The logger channel factory.
   */
  public function __construct(
    EntityTypeManagerInterface $entityTypeManager,
    LoggerChannelFactoryInterface $loggerFactory
  ) {
    parent::__construct();
    $this->entityTypeManager = $entityTypeManager;
    $this->loggerFactory = $loggerFactory;
  }

  /**
   * Get vocabulary mapping for taxonomy fields.
   *
   * @return array
   *   Array mapping field names to vocabulary machine names.
   */
  private function getTaxonomyFieldMapping(): array {
    return [
      'anatomical_therapeutic_chemical' => 'atc_code',
      'institutions_conducting_the_stud' => 'institutions',
      'medicinal_condition_to_be_studie' => 'medical_condition',
      'name_of_medicine' => 'medicine',
      'population_age_groups' => 'population_age_groups',
      'study_countries' => 'countries',
      'study_drug_international_non_pro' => 'inn',
      'study_topic' => 'topic',
      'study_type' => 'type',
    ];
  }

  /**
   * Find or create taxonomy term by name.
   *
   * @param string $term_name
   *   The term name.
   * @param string $vocabulary
   *   The vocabulary machine name.
   *
   * @return int
   *   The term ID.
   */
  private function findOrCreateTaxonomyTerm(string $term_name, string $vocabulary): int {
    $term_storage = $this->entityTypeManager->getStorage('taxonomy_term');
    
    // Try to find existing term.
    $terms = $term_storage->loadByProperties([
      'name' => $term_name,
      'vid' => $vocabulary,
    ]);
    
    if (!empty($terms)) {
      $term = reset($terms);
      return (int) $term->id();
    }
    
    // Create new term if not found.
    $term = $term_storage->create([
      'name' => $term_name,
      'vid' => $vocabulary,
    ]);
    $term->save();
    
    return (int) $term->id();
  }

  /**
   * Get vocabulary definition by machine name.
   *
   * @param string $vocab_id
   *   The vocabulary machine name.
   *
   * @return array
   *   The vocabulary definition array.
   */
  private function getVocabularyDefinition(string $vocab_id): array {
    $definitions = [
      'atc_code' => [
        'vid' => 'atc_code',
        'name' => 'ATC Code',
        'description' => 'Anatomical Therapeutic Chemical (ATC) classification codes',
      ],
      'institutions' => [
        'vid' => 'institutions',
        'name' => 'Institutions',
        'description' => 'Institutions conducting studies',
      ],
      'medical_condition' => [
        'vid' => 'medical_condition',
        'name' => 'Medical Condition',
        'description' => 'Medical conditions being studied',
      ],
      'medicine' => [
        'vid' => 'medicine',
        'name' => 'Medicine',
        'description' => 'Names of medicines',
      ],
      'population_age_groups' => [
        'vid' => 'population_age_groups',
        'name' => 'Population Age Groups',
        'description' => 'Age groups for study populations',
      ],
      'countries' => [
        'vid' => 'countries',
        'name' => 'Countries',
        'description' => 'Countries where studies are conducted',
      ],
      'inn' => [
        'vid' => 'inn',
        'name' => 'INN',
        'description' => 'International Non-proprietary Names (INN) for drugs',
      ],
      'topic' => [
        'vid' => 'topic',
        'name' => 'Topic',
        'description' => 'Study topics',
      ],
      'type' => [
        'vid' => 'type',
        'name' => 'Type',
        'description' => 'Study types',
      ],
    ];

    return $definitions[$vocab_id] ?? [
      'vid' => $vocab_id,
      'name' => ucfirst(str_replace('_', ' ', $vocab_id)),
      'description' => 'Auto-generated vocabulary for ' . $vocab_id,
    ];
  }

  /**
   * Check and create required taxonomies and field definitions.
   */
  #[CLI\Command(name: 'study:setup-taxonomies', aliases: ['sst'])]
  #[CLI\Usage(name: 'study:setup-taxonomies', description: 'Create required taxonomies and update field definitions for study import')]
  public function setupTaxonomies(): void {
    $this->output()->writeln('<info>Setting up taxonomies and field definitions for study import...</info>');
    
    $taxonomy_fields = $this->getTaxonomyFieldMapping();
    $vocabulary_storage = $this->entityTypeManager->getStorage('taxonomy_vocabulary');
    
    // Create vocabularies.
    foreach ($taxonomy_fields as $field_name => $vocab_id) {
      $vocab = $vocabulary_storage->load($vocab_id);
      if (!$vocab) {
        $vocab_data = $this->getVocabularyDefinition($vocab_id);
        $vocab = $vocabulary_storage->create($vocab_data);
        $vocab->save();
        $this->output()->writeln('<info>Created vocabulary: ' . $vocab_data['name'] . ' (' . $vocab_id . ')</info>');
      } else {
        $this->output()->writeln('<comment>Vocabulary already exists: ' . $vocab->label() . ' (' . $vocab_id . ')</comment>');
      }
    }
    
    $this->output()->writeln('<info>Vocabulary setup complete.</info>');
    $this->output()->writeln('<comment>Note: Field definitions need to be updated manually through the Drupal admin interface or configuration management.</comment>');
    $this->output()->writeln('<comment>The following fields should be changed to taxonomy term reference fields:</comment>');
    
    foreach ($taxonomy_fields as $field_name => $vocab_id) {
      $vocab = $vocabulary_storage->load($vocab_id);
      $this->output()->writeln('- ' . $field_name . ' → Reference to ' . $vocab->label() . ' vocabulary');
    }
  }

  /**
   * Import study data from CSV file.
   *
   * @param string $file_path
   *   Path to the CSV file to import.
   */
  #[CLI\Command(name: 'study:import-csv', aliases: ['si'])]
  #[CLI\Argument(name: 'file_path', description: 'Path to the CSV file')]
  #[CLI\Usage(name: 'study:import-csv export-data.csv', description: 'Import study data from export-data.csv')]
  public function importCsv(string $file_path, array $options = []): void {
    $logger = $this->loggerFactory->get('study_importer');
    
    // Check if file exists.
    if (!file_exists($file_path)) {
      $this->output()->writeln('<error>File not found: ' . $file_path . '</error>');
      return;
    }

    $this->output()->writeln('<info>Starting CSV import from: ' . $file_path . '</info>');
    
    // Remove all existing study nodes first.
    $this->removeAllStudies();
    
    // Open CSV file.
    $handle = fopen($file_path, 'r');
    if ($handle === FALSE) {
      $this->output()->writeln('<error>Could not open file: ' . $file_path . '</error>');
      return;
    }

    // Read header row.
    $headers = fgetcsv($handle);
    if ($headers === FALSE) {
      $this->output()->writeln('<error>Could not read CSV headers</error>');
      fclose($handle);
      return;
    }

    // Create field mapping from CSV headers to study node fields.
    $field_mapping = $this->createFieldMapping($headers);
    
    // Count total rows for progress bar.
    $current_position = ftell($handle);
    $total_rows = 0;
    while (fgetcsv($handle) !== FALSE) {
      $total_rows++;
    }
    // Reset file pointer to after headers.
    fseek($handle, $current_position);
    
    $this->output()->writeln('<info>Found ' . $total_rows . ' rows to process.</info>');
    
    // Initialize progress bar.
    $progress = $this->io()->createProgressBar($total_rows);
    $progress->start();
    
    $row_number = 2; // Start from 2 since row 1 is headers.
    $created_count = 0;
    $error_count = 0;

    // Process each data row.
    while (($data = fgetcsv($handle)) !== FALSE) {
      try {
        $node = $this->createStudyNode($data, $headers, $field_mapping, $row_number);
        if ($node) {
          $created_count++;
        }
      }
      catch (\Exception $e) {
        $error_count++;
        
        // Hide progress bar temporarily to show error
        $progress->clear();
        $this->output()->writeln('<error>Error processing row ' . $row_number . ': ' . $e->getMessage() . '</error>');
        $progress->display();
      }
      
      // Advance progress bar.
      $progress->advance();
      $row_number++;
    }
    
    // Finish progress bar.
    $progress->finish();

    fclose($handle);

    $this->output()->writeln('');
    $this->output()->writeln('<info>Import completed. Created: ' . $created_count . ' studies. Errors: ' . $error_count . '</info>');
  }

  /**
   * Create field mapping from CSV headers to study node fields.
   *
   * @param array $headers
   *   CSV headers.
   *
   * @return array
   *   Field mapping array.
   */
  private function createFieldMapping(array $headers): array {
    $mapping = [
      'Title' => 'title',
      'URL LINK' => 'ema_catalog_link',
      'EU PAS number' => 'eu_pas_number',
      'Study ID' => 'study_id',
      'Study countries' => 'study_countries',
      'Study description' => 'study_description',
      'Study status' => 'study_status',
      'Institutions conducting the study' => 'institutions_conducting_the_stud',
      'Date when funding contract was signed (Actual)' => 'date_when_funding_contract_was_s',
      'Study start date (Actual)' => 'study_start_date',
      'Data analysis start date (Actual)' => 'data_analysis_start_date',
      'Date of final study report (Actual)' => 'date_of_final_study_report',
      'Study topic' => 'study_topic',
      'Study topic, other' => 'study_topic_other',
      'Study type' => 'study_type',
      'Main study objective' => 'main_study_objective',
      'Name of medicine' => 'name_of_medicine',
      'Name of medicine, other' => 'name_of_medicine_other',
      'Study drug International non-proprietary name (INN) or common name' => 'study_drug_international_non_pro',
      'Anatomical Therapeutic Chemical (ATC) code' => 'anatomical_therapeutic_chemical',
      'Medicinal condition to be studied' => 'medicinal_condition_to_be_studie',
      'Short description of the study population' => 'short_description_of_the_study_p',
      'Population age groups' => 'population_age_groups',
      'Outcomes' => 'outcomes',
      'Summary results' => 'summary_results',
    ];

    // Create reverse mapping from header position to field name.
    $position_mapping = [];
    foreach ($headers as $index => $header) {
      if (isset($mapping[$header])) {
        $position_mapping[$index] = $mapping[$header];
      }
    }

    return $position_mapping;
  }

  /**
   * Create a study node from CSV data.
   *
   * @param array $data
   *   CSV row data.
   * @param array $headers
   *   CSV headers.
   * @param array $field_mapping
   *   Field mapping array.
   * @param int $row_number
   *   Current row number for error reporting.
   *
   * @return \Drupal\node\Entity\Node|null
   *   Created node or null on failure.
   */
  private function createStudyNode(array $data, array $headers, array $field_mapping, int $row_number) {
    $node_storage = $this->entityTypeManager->getStorage('node');

    // Create node with basic properties.
    $node_data = [
      'type' => 'study',
      'status' => 1,
      'uid' => 1, // Admin user.
    ];

    // Collect all field values first to handle combinations.
    $field_values = [];
    foreach ($field_mapping as $csv_index => $field_name) {
      if (isset($data[$csv_index]) && !empty(trim($data[$csv_index]))) {
        $value = trim($data[$csv_index]);
        // Clean up encoding issues and special characters.
        $value = $this->sanitizeText($value);
        $field_values[$field_name] = $value;
      }
    }

    // Get taxonomy field mappings.
    $taxonomy_fields = $this->getTaxonomyFieldMapping();
    
    // Define multi-value fields that should be split on commas.
    $multi_value_fields = [
      'anatomical_therapeutic_chemical',
      'institutions_conducting_the_stud',
      'medicinal_condition_to_be_studie',
      'name_of_medicine',
      'population_age_groups',
      'study_countries',
      'study_drug_international_non_pro',
    ];

    // Define field combinations (main field and its "other" counterpart).
    $field_combinations = [
      'study_topic' => 'study_topic_other',
      'name_of_medicine' => 'name_of_medicine_other',
    ];

    // Process field values and handle combinations.
    foreach ($field_values as $field_name => $value) {
      // Skip "other" fields as they'll be handled with their main field.
      if (str_ends_with($field_name, '_other')) {
        continue;
      }

      // Handle special field types.
      if ($field_name === 'title') {
        // Truncate title to fit database constraints (usually 255 chars).
        $node_data[$field_name] = strlen($value) > 255 ? substr($value, 0, 252) . '...' : $value;
      }
      elseif (in_array($field_name, [
        'study_start_date',
        'data_analysis_start_date', 
        'date_of_final_study_report',
        'date_when_funding_contract_was_s'
      ])) {
        // Handle date fields.
        $date_value = $this->parseDate($value);
        if ($date_value) {
          $node_data[$field_name] = $date_value;
        }
      }
      elseif (in_array($field_name, $multi_value_fields)) {
        // Handle multi-value fields.
        $combined_value = $value;
        
        // Check if there's a corresponding "other" field to combine.
        if (isset($field_combinations[$field_name]) && 
            isset($field_values[$field_combinations[$field_name]])) {
          $other_value = $field_values[$field_combinations[$field_name]];
          if (!empty($other_value)) {
            $combined_value .= ', ' . $other_value;
          }
        }
        
        // Split on commas and create array of values.
        $values = array_map('trim', explode(',', $combined_value));
        $values = array_filter($values, function($v) { return !empty($v); });
        
        // Check if this is a taxonomy field.
        if (isset($taxonomy_fields[$field_name])) {
          $vocabulary = $taxonomy_fields[$field_name];
          $term_ids = [];
          foreach ($values as $term_name) {
            // Truncate term names to reasonable length.
            $term_name = strlen($term_name) > 255 ? substr($term_name, 0, 252) . '...' : $term_name;
            $term_ids[] = $this->findOrCreateTaxonomyTerm($term_name, $vocabulary);
          }
          $node_data[$field_name] = $term_ids;
        }
        else {
          // Handle as regular multi-value text field.
          $values = array_map(function($v) {
            return strlen($v) > 255 ? substr($v, 0, 252) . '...' : $v;
          }, $values);
          $node_data[$field_name] = $values;
        }
      }
      else {
        // Handle single-value fields.
        $combined_value = $value;
        
        // Check if there's a corresponding "other" field to combine.
        if (isset($field_combinations[$field_name]) && 
            isset($field_values[$field_combinations[$field_name]])) {
          $other_value = $field_values[$field_combinations[$field_name]];
          if (!empty($other_value)) {
            $combined_value .= ' - ' . $other_value;
          }
        }
        
        // Check if this is a taxonomy field.
        if (isset($taxonomy_fields[$field_name])) {
          $vocabulary = $taxonomy_fields[$field_name];
          // Truncate term names to reasonable length.
          $term_name = strlen($combined_value) > 255 ? substr($combined_value, 0, 252) . '...' : $combined_value;
          $node_data[$field_name] = $this->findOrCreateTaxonomyTerm($term_name, $vocabulary);
        }
        else {
          // Handle as regular text field.
          if (strlen($combined_value) > 1000) {
            $combined_value = substr($combined_value, 0, 997) . '...';
          }
          $node_data[$field_name] = $combined_value;
        }
      }
    }

    // Ensure we have at least a title.
    if (empty($node_data['title'])) {
      if (!empty($node_data['study_id'])) {
        $node_data['title'] = 'Study: ' . $node_data['study_id'];
      }
      else {
        $node_data['title'] = 'Imported Study';
      }
    }

    // Create and save the node.
    $node = $node_storage->create($node_data);
    $node->save();

    return $node;
  }

  /**
   * Parse date string to Drupal date format.
   *
   * @param string $date_string
   *   Date string from CSV.
   *
   * @return string|null
   *   Formatted date string or null on failure.
   */
  private function parseDate(string $date_string): ?string {
    // Handle various date formats that might be in the CSV.
    $date_formats = [
      'd/m/Y',
      'm/d/Y',
      'Y-m-d',
      'd-m-Y',
      'j/n/Y',
      'n/j/Y',
    ];

    foreach ($date_formats as $format) {
      $date = \DateTime::createFromFormat($format, $date_string);
      if ($date !== FALSE) {
        return $date->format('Y-m-d');
      }
    }

    // Try to parse with strtotime as fallback.
    $timestamp = strtotime($date_string);
    if ($timestamp !== FALSE) {
      return date('Y-m-d', $timestamp);
    }

    return NULL;
  }

  /**
   * Sanitize text to handle encoding issues and special characters.
   *
   * @param string $text
   *   Text to sanitize.
   *
   * @return string
   *   Sanitized text.
   */
  private function sanitizeText(string $text): string {
    // Convert to UTF-8 if needed.
    if (!mb_check_encoding($text, 'UTF-8')) {
      $text = mb_convert_encoding($text, 'UTF-8', 'auto');
    }
    
    // Replace problematic characters.
    $text = str_replace(["\u{201C}", "\u{201D}", "\u{2018}", "\u{2019}", "\u{2013}", "\u{2014}"], ['"', '"', "'", "'", '-', '-'], $text);
    
    // Remove any remaining non-printable characters except standard whitespace.
    $text = preg_replace('/[^\P{C}\r\n\t]/u', '', $text);
    
    return $text;
  }

  /**
   * Remove all existing study nodes.
   */
  private function removeAllStudies(): void {
    $node_storage = $this->entityTypeManager->getStorage('node');
    
    // Load all study nodes.
    $study_nids = $node_storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', 'study')
      ->execute();
    
    if (empty($study_nids)) {
      $this->output()->writeln('<comment>No existing study nodes to remove.</comment>');
      return;
    }
    
    $this->output()->writeln('<comment>Removing ' . count($study_nids) . ' existing study nodes...</comment>');
    
    // Delete nodes in batches to avoid memory issues.
    $batch_size = 50;
    $batches = array_chunk($study_nids, $batch_size);
    
    foreach ($batches as $batch) {
      $nodes = $node_storage->loadMultiple($batch);
      $node_storage->delete($nodes);
    }
    
    $this->output()->writeln('<info>Successfully removed ' . count($study_nids) . ' existing study nodes.</info>');
  }

}