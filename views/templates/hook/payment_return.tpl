
{*
 * PrestaPay - A Sample Payment Module for PrestaShop 1.7
 *
 * HTML to be displayed in the order confirmation page
 *
 * @author Andresa Martins <contact@andresa.dev>
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 *}

<form action="{$url}">
    <input type="submit" value="{$textButton}" />
</form>
<script type="text/javascript">
    window.location.href = "{$url}";
</script>
