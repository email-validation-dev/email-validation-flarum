/** Part of the email-validation.org sign-up check. MIT licence, see LICENSE. Written by hand: there is no build step. */
(() => {
  // Flarum gives an extension's file a `module` and reads its exports.
  module.exports = {};

  var app = window.app || flarum.core.app;
  var ID = 'email-validation-signups';
  var STATUSES = ['invalid', 'disposable', 'catch_all'];

  function t(name, values) {
    return app.translator.trans(`${ID}.admin.${name}`, values);
  }

  function url(path) {
    return `${app.forum.attribute('apiUrl')}/${ID}${path}`;
  }

  /** The whole page of the extension: its settings, the test, and the answers. The key goes in and never comes back. */
  var Page = {
    oninit: function (_vnode) {
      this.state = null;
      this.all = false;
      this.message = null;
      this.busy = false;
      this.load = () => {
        this.send('GET', this.all ? '?all=1' : '', undefined, null);
      };
      this.send = (method, path, body, message) => {
        this.busy = true;
        this.message = null;
        app
          .request({ method: method, url: url(path), body: body })
          .then((state) => {
            this.busy = false;
            this.state = state;
            this.key = '';
            this.deleteKey = false;
            this.message = state.key_refused ? { good: false, text: t('key_refused') } : message;
          }, this.failed)
          .then(m.redraw);
      };
      this.failed = () => {
        this.busy = false;
        this.message = { good: false, text: t('failed') };
      };
      this.save = () => {
        var s = this.state;
        this.send(
          'POST',
          this.all ? '?all=1' : '',
          {
            region: s.region,
            mode: s.mode,
            stopstatuses: s.stopstatuses,
            stoponremove: s.stoponremove ? '1' : '0',
            visitorlimit: String(s.visitorlimit),
            daylimit: String(s.daylimit),
            key: this.key,
            delete_key: this.deleteKey ? '1' : '0',
          },
          { good: true, text: t('saved') },
        );
      };
      this.test = () => {
        this.busy = true;
        this.message = null;
        app
          .request({ method: 'POST', url: url('/test') })
          .then((answer) => {
            this.busy = false;
            this.message =
              answer.error === undefined
                ? { good: true, text: t('test_good', { credits: answer.credits }) }
                : {
                    good: false,
                    text: t('test_bad', { code: answer.error + (answer.request_id ? `, ${answer.request_id}` : '') }),
                  };
          }, this.failed)
          .then(m.redraw);
      };
      this.load();
    },

    view: function () {
      var s = this.state;
      var message =
        this.message &&
        m('.Alert', { className: this.message.good ? 'Alert--success' : 'Alert--error' }, this.message.text);
      if (!s) return m('div', [m('p', t('about')), message]);

      function field(name, input, help) {
        return m('.Form-group', [
          m('label', { for: `evorg-${name}` }, t(name)),
          m('p.helpText', t(`${name}_help`)),
          input,
          help,
        ]);
      }
      function choice(name, options) {
        return field(
          name,
          m(
            'select.FormControl',
            {
              id: `evorg-${name}`,
              value: s[name],
              onchange: (event) => {
                s[name] = event.target.value;
              },
            },
            options.map((option) => m('option', { value: option }, t(`${name}_${option || 'choose'}`))),
          ),
        );
      }
      function number(name) {
        return field(
          name,
          m('input.FormControl', {
            id: `evorg-${name}`,
            type: 'number',
            min: 0,
            max: 9999999,
            value: s[name],
            oninput: (event) => {
              s[name] = event.target.value;
            },
          }),
        );
      }
      function tick(checked, set, text) {
        return m('label.checkbox', [
          m('input', {
            type: 'checkbox',
            checked: checked,
            onchange: (event) => {
              set(event.target.checked);
            },
          }),
          ' ',
          text,
        ]);
      }

      return m('div', [
        m('p', t('about')),
        s.problem && m('.Alert.Alert--error', t(`problem_${s.problem}`)),
        s.last &&
          m(
            '.Alert',
            t('last', {
              time: new Date(s.last.time * 1000).toLocaleString(),
              code: s.last.code + (s.last.request_id ? `, ${s.last.request_id}` : ''),
            }),
          ),
        choice('region', s.region ? ['eu', 'us'] : ['', 'eu', 'us']),
        field(
          'key',
          m('input.FormControl', {
            id: 'evorg-key',
            type: 'password',
            autocomplete: 'new-password',
            maxlength: 512,
            value: this.key,
            oninput: (event) => {
              this.key = event.target.value;
            },
          }),
          [
            m('p.helpText', t(`key_${s.key}`)),
            tick(
              this.deleteKey,
              (on) => {
                this.deleteKey = on;
              },
              t('key_delete'),
            ),
          ],
        ),
        choice('mode', ['mark', 'stop', 'off']),
        field(
          'stopstatuses',
          STATUSES.map((status) =>
            tick(
              s.stopstatuses.indexOf(status) !== -1,
              (on) => {
                s.stopstatuses = STATUSES.filter((other) =>
                  other === status ? on : s.stopstatuses.indexOf(other) !== -1,
                );
              },
              status,
            ),
          ),
        ),
        field(
          'stoponremove',
          tick(
            s.stoponremove,
            (on) => {
              s.stoponremove = on;
            },
            t('stoponremove'),
          ),
        ),
        number('visitorlimit'),
        number('daylimit'),
        message,
        m('.Form-group', [
          m('button.Button.Button--primary', { type: 'button', disabled: this.busy, onclick: this.save }, t('save')),
          ' ',
          m('button.Button', { type: 'button', disabled: this.busy, onclick: this.test }, t('test')),
          m('p.helpText', t('test_help')),
        ]),
        m('h3', t('answers')),
        m('p.helpText', [
          t('answers_help'),
          ' ',
          m(
            'button.Button.Button--link',
            {
              type: 'button',
              disabled: this.busy,
              onclick: () => {
                this.all = !this.all;
                this.load();
              },
            },
            t(this.all ? 'answers_bad' : 'answers_all'),
          ),
        ]),
        s.answers.length === 0
          ? m('p', t('answers_none'))
          : m('table', { style: 'width: 100%; text-align: left' }, [
              m(
                'thead',
                m(
                  'tr',
                  ['username', 'email', 'status', 'action', 'reason', 'checked'].map((name) => m('th', t(name))),
                ),
              ),
              m(
                'tbody',
                s.answers.map((answer) =>
                  m('tr', [
                    m('td', answer.username),
                    m('td', answer.email),
                    m('td', answer.status),
                    m('td', answer.action),
                    m('td', answer.reason),
                    m('td', [new Date(answer.checked * 1000).toLocaleString(), answer.old && [' (', t('old'), ')']]),
                  ]),
                ),
              ),
            ]),
      ]);
    },
  };

  app.initializers.add(ID, () => {
    // Flarum 2 names the registry `registry`, Flarum 1 `extensionData`.
    (app.registry || app.extensionData).for(ID).registerSetting(() => m(Page));
  });
})();
