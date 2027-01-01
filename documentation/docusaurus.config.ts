import {themes as prismThemes} from 'prism-react-renderer';
import type {Config} from '@docusaurus/types';
import type * as Preset from '@docusaurus/preset-classic';

// This runs in Node.js - Don't use client-side code here (browser APIs, JSX...)

const versioningReady = process.env.DOCUSAURUS_VERSIONING_READY === '1';

const config: Config = {
  title: 'eLabFTW Documentation',
  tagline: 'Official documentation',
  favicon: 'img/favicon.ico',
  plugins: [
    [
      "@cmfcmf/docusaurus-search-local",
      {
        indexBlog: false,
        language: ['en', 'fr'],
      },
    ],
  ],

  // Future flags, see https://docusaurus.io/docs/api/docusaurus-config#future
  future: {
    v4: true, // Improve compatibility with the upcoming Docusaurus v4
  },

  // Set the production url of your site here
  url: 'https://doc.elabftw.net',
  // Set the /<baseUrl>/ pathname under which your site is served
  // For GitHub pages deployment, it is often '/<projectName>/'
  //baseUrl: '/',
  baseUrl: '/',

  onBrokenLinks: 'throw',

  i18n: {
    defaultLocale: 'en',
    locales: ['en', 'fr'],
  },

  presets: [
    [
      'classic',
      {
        docs: {
          sidebarPath: './sidebars.ts',
          // Use current while creating the versions, then make 6.1 the default.
          lastVersion: versioningReady ? '6.1' : 'current',

          versions: {
            current: {
              label: 'Edge',
              path: 'edge',
              banner: 'unreleased',
            },
            ...(versioningReady && {
              '6.1': {
                label: '6.1',
                path: '',
                banner: 'none',
              },
              '6.0': {
                label: '6.0',
                banner: 'unmaintained',
              },
              '5.6': {
                label: '5.6',
                banner: 'unmaintained',
              },
            }),
          },

          // Point "Edit this page" to the correct Git branch.
          editUrl: ({version, docPath, locale}) => {
            const branch = version === 'current'
              ? 'master'
              : `release/${version}`;

            const directory = locale === 'en'
              ? 'docs'
              : `i18n/${locale}/docusaurus-plugin-content-docs/current`;

            return `https://github.com/elabftw/elabftw/edit/${branch}/documentation/${directory}/${docPath}`;
          },
        },
        blog: false,
        theme: {
          customCss: './src/css/custom.css',
        },
      } satisfies Preset.Options,
    ],
  ],

  themeConfig: {
    image: 'img/elabftw-logo.png',
    docs: {
      versionPersistence: 'none',
    },
    colorMode: {
      respectPrefersColorScheme: true,
    },
    navbar: {
      title: 'Home',
      logo: {
        alt: 'elabftw logo',
        src: 'img/elabftw-logo-only.svg',
      },
      items: [
         {
        type: "docSidebar",
        sidebarId: "installSidebar",
        label: "Installation",
        position: "left",
      },
      {
        type: "docSidebar",
        sidebarId: "usageSidebar",
        label: "Usage",
        position: "left",
      },
      {
        type: "docSidebar",
        sidebarId: "tutorialsSidebar",
        label: "Tutorials",
        position: "left",
      },
      {
        type: "docSidebar",
        sidebarId: "contributingSidebar",
        label: "Contributing",
        position: "left",
      },
      {
        type: 'localeDropdown',
        position: 'right',
      },
      {
        type: 'docsVersionDropdown',
        position: 'right',
      },
      ],
    },
    footer: {
      style: 'dark',
      links: [
        {
          title: 'Links',
          items: [
            {
              href: 'https://www.deltablot.com/posts',
              label: 'Blog',
            },
            {
              href: 'https://www.deltablot.com/elabftw',
              label: 'Get hosted',
            },
            {
              href: 'https://www.elabftw.net',
              label: 'Official Website',
            },
          ],
        },
        {
          title: 'Community',
          items: [
            {
              label: 'Chat',
              href: 'https://gitter.im/elabftw/elabftw',
            },
            {
              label: 'Forum',
              href: 'https://github.com/elabftw/elabftw/discussions/',
            },
            {
              label: 'Fediverse',
              href: 'https://pouet.chapril.org/@deltablot',
            },
          ],
        },
        {
          title: 'More',
          items: [
            {
              label: 'Documentation source code',
              href: 'https://github.com/elabftw/elabftw/tree/master/documentation',
            },
            {
              label: 'Application source code',
              href: 'https://github.com/elabftw/elabftw',
            },
            {
              label: 'The ELN Consortium',
              href: 'https://the.elnconsortium.org',
            },
          ],
        },
      ],
      copyright: `Copyright © ${new Date().getFullYear()} Deltablot SAS. Built with Docusaurus.`,
    },
    prism: {
      theme: prismThemes.github,
      darkTheme: prismThemes.dracula,
    },
  } satisfies Preset.ThemeConfig,
};

export default config;
