import { useEffect, useState } from 'react';
import { useFetchClient } from '@strapi/strapi/admin';

let cached = null;

/** The Content Manager's content types by uid: `{ displayName, kind, draftAndPublish }`, fetched once per page load. */
export const useContentTypes = () => {
  const { get } = useFetchClient();
  const [byUid, setByUid] = useState({});

  useEffect(() => {
    cached ??= get('/content-manager/content-types').then(
      ({ data }) =>
        Object.fromEntries(
          (data.data ?? []).map((type) => [
            type.uid,
            {
              displayName: type.info?.displayName ?? type.uid,
              kind: type.kind,
              draftAndPublish: type.options?.draftAndPublish === true,
            },
          ])
        ),
      () => {
        cached = null;
        return {};
      }
    );
    let active = true;
    cached.then((types) => active && setByUid(types));
    return () => {
      active = false;
    };
  }, [get]);

  return byUid;
};

/** The Content Manager edit view of an entry (admin-relative path). */
export const editViewPath = (contentType, kind, documentId, locale) => {
  const query = locale ? `?plugins[i18n][locale]=${encodeURIComponent(locale)}` : '';

  return kind === 'singleType'
    ? `/content-manager/single-types/${contentType}${query}`
    : `/content-manager/collection-types/${contentType}/${documentId}${query}`;
};
