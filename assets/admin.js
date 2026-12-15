/* WP AI Chat — admin helpers: colour pickers, media picker, FAQ rows. */
jQuery(function ($) {
  $('.svc-color').wpColorPicker();

  $(document).on('click', '.svc-media', function (e) {
    e.preventDefault();
    var target = $('#' + $(this).data('target'));
    var frame = wp.media({ title: 'Choose image', multiple: false, library: { type: 'image' } });
    frame.on('select', function () { target.val(frame.state().get('selection').first().toJSON().url); });
    frame.open();
  });

  $('#svc-faq-add').on('click', function () {
    var row = $('#svc-faqs .svc-faq').last().clone();
    row.find('input, textarea').val('');
    $('#svc-faqs').append(row);
    row.find('input').trigger('focus');
  });
  $(document).on('click', '.svc-faq-del', function () {
    var rows = $('#svc-faqs .svc-faq');
    if (rows.length > 1) $(this).closest('.svc-faq').remove();
    else $(this).closest('.svc-faq').find('input, textarea').val('');
  });
});
