/*
 * Joomla! component MageBridge
 *
 * @author Yireo (info@yireo.com)
 * @package MageBridge
 * @copyright Copyright 2016
 * @link https://www.yireo.com
 */

// Initialize jquery
$j = jQuery.noConflict();

$j(document).ready(function(){
    $j('input[name="disable_css_all"]').change(function() {
        if(this.value == 2 || this.value == 3) {
            document.getElementById('disable_css_mage').disabled = false;
        } else {
            document.getElementById('disable_css_mage').disabled = true;
        }
    });
});
