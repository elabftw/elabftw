import Translate, {translate} from '@docusaurus/Translate';
import type {ReactNode} from 'react';
import clsx from 'clsx';
import Link from '@docusaurus/Link';
import {useLatestVersion} from '@docusaurus/plugin-content-docs/client';
import Layout from '@theme/Layout';
import HomepageFeatures from '@site/src/components/HomepageFeatures';
import Heading from '@theme/Heading';

import styles from './index.module.css';

const title = translate({message: "eLabFTW Documentation"});

function HomepageHeader(): ReactNode {
  const version = useLatestVersion(undefined);

  const getDocPath = (id: string): string => {
    const doc = version.docs.find(candidate => candidate.id === id);

    if (!doc) {
      throw new Error(
        `Documentation page "${id}" does not exist in version "${version.name}".`,
      );
    }

    return doc.path;
  };

  return (
    <header className={clsx('hero hero--primary', styles.heroBanner)}>
      <div className="container">
        <Heading as="h1" className="hero__title">
          {title}
        </Heading>

        <p className="hero__subtitle"><Translate>Official documentation</Translate></p>

        <div className={styles.buttons}>
          <Link
            className="button button--secondary button--lg"
            to={getDocPath('install/intro')}>
            <Translate>Install it</Translate>
          </Link>

          <Link
            className="button button--secondary button--lg"
            to={getDocPath('usage/intro')}>
            <Translate>Use it</Translate>
          </Link>
        </div>
      </div>
    </header>
  );
}

export default function Home(): ReactNode {
  return (
    <Layout
      title={title}
      description={translate({message: "Official eLabFTW documentation"})}>
      <HomepageHeader />

      <main>
        <HomepageFeatures />
      </main>
    </Layout>
  );
}
