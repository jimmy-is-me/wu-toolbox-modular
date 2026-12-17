(function($){
    $(document).on('found_variation reset_data','.variations_form',function(event,variation){
        const badge=$(this).closest('.product').find('.wutm-pfs-product').first();
        if (!badge.length) return;
        if (badge.data('initial')===undefined) badge.data('initial',badge.html());
        badge.html(variation ? (variation.wutm_pfs || '') : badge.data('initial'));
    });
})(jQuery);
