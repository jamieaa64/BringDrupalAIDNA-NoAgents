/**
 * @file
 * JavaScript for the study search functionality.
 */

(function ($, Drupal) {
  'use strict';

  /**
   * Study search behavior.
   */
  Drupal.behaviors.studySearch = {
    attach: function (context, settings) {
      const $form = $('#study-search-form', context).once('study-search');
      
      if ($form.length) {
        const $submitButton = $form.find('input[type="submit"]');
        const $textarea = $form.find('textarea[name="search_query"]');
        
        // Add loading functionality.
        $form.on('submit', function() {
          // Disable submit button and show loading state.
          $submitButton.prop('disabled', true)
            .val(Drupal.t('Searching...'))
            .addClass('loading');
          
          // Add loading indicator.
          if (!$form.find('.study-search-loading').length) {
            $form.append('<div class="study-search-loading active"><div class="study-search-spinner"></div>' + Drupal.t('Searching for studies...') + '</div>');
          } else {
            $form.find('.study-search-loading').addClass('active');
          }
        });

        // Character counter for textarea.
        $textarea.on('input', function() {
          const currentLength = $(this).val().length;
          const maxLength = 1000; // Reasonable limit for search queries
          
          let $counter = $form.find('.character-counter');
          if (!$counter.length) {
            $counter = $('<div class="character-counter"></div>');
            $(this).after($counter);
          }
          
          $counter.text(currentLength + '/' + maxLength + ' characters');
          
          if (currentLength > maxLength) {
            $counter.addClass('over-limit');
            $(this).addClass('over-limit');
          } else {
            $counter.removeClass('over-limit');
            $(this).removeClass('over-limit');
          }
        });

        // Auto-resize textarea.
        $textarea.on('input', function() {
          this.style.height = 'auto';
          this.style.height = (this.scrollHeight) + 'px';
        });

        // Example queries functionality.
        if (!$form.find('.example-queries').length) {
          const examples = [
            Drupal.t('Show me ongoing cancer studies in Germany'),
            Drupal.t('Find pediatric diabetes trials'),
            Drupal.t('Completed cardiovascular research with aspirin'),
            Drupal.t('Observational studies on elderly patients')
          ];

          let $exampleContainer = $('<div class="example-queries"><strong>' + Drupal.t('Example searches:') + '</strong></div>');
          
          examples.forEach(function(example) {
            let $example = $('<button type="button" class="example-query">' + example + '</button>');
            $example.on('click', function(e) {
              e.preventDefault();
              $textarea.val(example).trigger('input').focus();
            });
            $exampleContainer.append($example);
          });

          $textarea.after($exampleContainer);
        }
      }

      // Handle redirect countdown.
      const $results = $('.study-search-results', context);
      if ($results.length && $results.find('script').length) {
        let countdown = 3;
        const $countdownDiv = $('<div class="redirect-countdown">' + Drupal.t('Redirecting in @count seconds...', {'@count': countdown}) + '</div>');
        $results.prepend($countdownDiv);
        
        const countdownInterval = setInterval(function() {
          countdown--;
          if (countdown > 0) {
            $countdownDiv.text(Drupal.t('Redirecting in @count seconds...', {'@count': countdown}));
          } else {
            $countdownDiv.text(Drupal.t('Redirecting now...'));
            clearInterval(countdownInterval);
          }
        }, 1000);
      }
    }
  };

})(jQuery, Drupal);