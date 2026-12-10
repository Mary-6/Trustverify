@if($smartsuppKey = config('services.smartsupp.key'))
<script type="text/javascript">
var _smartsupp = _smartsupp || {};
_smartsupp.key = @json($smartsuppKey);
window.smartsupp||(function(d) {
  var s,c,o=smartsupp=function(){ o._.push(arguments)};o._=[];
  s=d.getElementsByTagName('script')[0];c=d.createElement('script');
  c.type='text/javascript';c.charset='utf-8';c.async=true;
  c.src='https://www.smartsuppchat.com/loader.js?';s.parentNode.insertBefore(c,s);
})(document);
@auth
smartsupp('name', @json(auth()->user()->name));
smartsupp('email', @json(auth()->user()->email));
@endauth
</script>
<noscript>Powered by <a href="https://www.smartsupp.com" target="_blank" rel="noopener">Smartsupp</a></noscript>
@endif
