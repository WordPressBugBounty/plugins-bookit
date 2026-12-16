import Vue from 'vue'
import Vuex from 'vuex'
import Axios from 'axios'
import VueAxios from 'vue-axios'
import Toasted from 'vue-toasted'
import mixin from '@mixins/index'
import moment from 'moment-timezone'
import Bookit from '@views/bookit'
import store from '@store/index'
const _ = require('lodash')
const $ = require('jquery')

/**
 * Init Moment
 */
moment.tz.setDefault('GMT');
Vue.prototype.moment = moment;
Vue.filter('moment', function (date, format) {
  return moment(date).format(format);
});
Vue.use(Vuex)


$( document ).ready(() => {
  Vue.use( VueAxios, Axios );
  Vue.mixin( mixin );
  Vue.use( Toasted);

  /*
   * Mount only the calendars the server registered, and render them with a render function
   * rather than compiling markup found on the page.
   */
  const calendars = Array.isArray( window.bookit_calendars ) ? window.bookit_calendars : [];

  calendars.forEach( ( calendar ) => {
    const el = document.getElementById( calendar.id );

    if ( ! el ) {
      return;
    }

    new Vue({
      el,
      beforeCreate() {
        this.$store = createStore(_.cloneDeep(store));
      },
      render: ( h ) => h( 'div', { attrs: { id: 'bookit-app' }, class: 'bookit-app' }, [
        h( Bookit, { props: calendar.props } ),
      ] ),
    });
  });

});

function createStore (store) {
  return new Vuex.Store(store);
}

