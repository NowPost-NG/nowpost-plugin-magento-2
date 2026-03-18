/**
 * NowPost ClickCollect RequireJS Configuration
 */
var config = {
  paths: {
    nowpost_clickcollect: "NowPost_ClickCollect/js",
  },
  map: {
    '*': {
      nowpostWidget: 'NowPost_ClickCollect/js/nowpost-widget.iife'
    }
  },
  shim: {
    'NowPost_ClickCollect/js/nowpost-widget.iife': {
      exports: 'NowPostWidget'
    }
  }
};
