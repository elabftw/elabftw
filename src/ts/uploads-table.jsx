/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

/**
 * Code related to the table of attached files present on the Attachments tab of the profile page
 */
import {
  CellStyleModule,
  ClientSideRowModelModule,
  ColumnAutoSizeModule,
  ColumnApiModule,
  ModuleRegistry,
  PaginationModule,
  QuickFilterModule,
  TextFilterModule,
  provideGlobalGridOptions,
} from 'ag-grid-community';
import { AgGridReact } from 'ag-grid-react';
import 'ag-grid-community/styles/ag-grid.css';
import React, { useEffect, useMemo, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { ApiC } from './api';
import { DEFAULT_AG_GRID_PAGINATION, formatBytes } from './misc';
import { notify } from './notify';
import i18next from './i18n';
import { getAgGridTheme } from './theme';
import AgGridTableOptions from './ag-grid-table-options';

const COLUMN_STATE_STORAGE_KEY = 'persistent_uploads_table_column_state_v1';

// all the uploads of the user are loaded, and the table does the sorting, filtering and pagination
const MAX_UPLOADS_LIMIT = 9999999;

// values match the State enum
const STATE_OPTIONS = [
  { value: '1', label: 'state-normal' },
  { value: '2', label: 'state-archived' },
  { value: '1,2', label: 'state-normal-or-archived' },
  { value: '3', label: 'state-deleted' },
];

provideGlobalGridOptions({ theme: 'legacy' });
ModuleRegistry.registerModules([
  CellStyleModule, // needed for type: 'rightAligned' which uses colDef.cellClass
  ClientSideRowModelModule,
  ColumnAutoSizeModule,
  ColumnApiModule,
  PaginationModule,
  TextFilterModule,
  QuickFilterModule,
]);

const getStoredColumnState = () => {
  try {
    return JSON.parse(
      localStorage.getItem(COLUMN_STATE_STORAGE_KEY) ?? 'null'
    );
  } catch {
    return null;
  }
};

const storeColumnState = api => {
  try {
    localStorage.setItem(
      COLUMN_STATE_STORAGE_KEY,
      JSON.stringify(api.getColumnState())
    );
  } catch {
    // localStorage might be unavailable
  }
};

const getParentUrl = data => {
  const url = `${data.page}.php?mode=view&id=${data.entity_id}`;
  // templates are shown in the user control panel
  return data.page === 'ucp' ? `${url}&tab=3&templateid=${data.entity_id}` : url;
};

const FilenameRenderer = ({ data, value }) => {
  return (
    <a target='_blank' rel='noopener' href={`/api/v2/${data.type}/${data.entity_id}/uploads/${data.id}?format=binary`}>
      {value}
    </a>
  );
};

const ParentRenderer = ({ data, value }) => {
  // the parent entry might not exist anymore
  if (!data.entity_id) {
    return <span className='p-1'>&ndash;</span>;
  }
  return <a href={getParentUrl(data)}>{value}</a>;
};

const UploadsTable = () => {
  const [rowData, setRowData] = useState([]);
  const [gridApi, setGridApi] = useState(null);
  const [state, setState] = useState(STATE_OPTIONS[0].value);
  const [isLoading, setIsLoading] = useState(false);

  const onGridReady = event => {
    const columnState = getStoredColumnState();

    if (Array.isArray(columnState)) {
      event.api.applyColumnState({
        state: columnState,
        applyOrder: true,
      });
    }
    setGridApi(event.api);
  };

  const columnStateChanged = event => {
    if (event.finished === false) {
      return;
    }

    storeColumnState(event.api);
  };

  const onQuickFilterChange = e => {
    gridApi?.setGridOption('quickFilterText', e.target.value);
  };

  const [columnDefs] = useState([
    { field: 'real_name', headerName: i18next.t('filename'), cellRenderer: FilenameRenderer, flex: 1, minWidth: 250 },
    { field: 'comment', headerName: i18next.t('comment'), valueGetter: p => p.data.comment ?? '' },
    { field: 'created_at', headerName: i18next.t('created-at'), sort: 'desc' },
    {
      field: 'entity_title',
      headerName: i18next.t('parent-entry'),
      cellRenderer: ParentRenderer,
      valueGetter: p => p.data.entity_title ?? '',
    },
    {
      field: 'filesize',
      headerName: i18next.t('file-size'),
      type: 'rightAligned',
      // the value is the number of bytes, so sorting works across units (see #7857)
      valueGetter: p => Number(p.data.filesize ?? 0),
      valueFormatter: p => formatBytes(p.value),
      // but filtering is done on what is displayed
      filterValueGetter: p => formatBytes(Number(p.data.filesize ?? 0)),
      getQuickFilterText: p => formatBytes(p.value),
    },
  ]);

  const fetchData = async () => {
    setIsLoading(true);
    try {
      const uploads = await ApiC.getJson(`users/me/uploads?limit=${MAX_UPLOADS_LIMIT}&state=${state}`);
      setRowData(uploads);
    } catch (error) {
      notify.error(error);
      console.error(`Could not load attached files: ${error}`);
    } finally {
      setIsLoading(false);
    }
  };

  useEffect(() => {
    fetchData();
  }, [state]);

  const defaultColDef = useMemo(() => {
    return {
      filter: 'agTextColumnFilter',
      floatingFilter: true,
    };
  }, []);

  return (
    <>
      <div className='d-flex align-items-center mb-2'>
        <input
          type='text'
          placeholder={i18next.t('search')}
          onChange={onQuickFilterChange}
          className='form-control mr-2'
          aria-label={i18next.t('search')}
        />
        <select
          className='form-control mr-2 w-auto'
          value={state}
          onChange={e => setState(e.target.value)}
          aria-label={i18next.t('state')}
        >
          {STATE_OPTIONS.map(option => (
            <option key={option.value} value={option.value}>{i18next.t(option.label)}</option>
          ))}
        </select>
        <button
          type='button'
          className='btn btn-secondary btn-sm text-nowrap'
          onClick={fetchData}
          disabled={isLoading}
          aria-label={i18next.t('refresh')}
        >
          <i className={`fas fa-rotate mr-1 ${isLoading ? 'fa-spin' : ''}`}></i>{i18next.t('refresh')}
        </button>
      </div>
      <div
        className={`ag-grid-table-wrapper position-relative ${getAgGridTheme()}`}
        style={{ height: 650 }}
      >
        <AgGridReact
          rowData={rowData}
          columnDefs={columnDefs}
          defaultColDef={defaultColDef}
          onColumnResized={columnStateChanged}
          onColumnMoved={columnStateChanged}
          onColumnVisible={columnStateChanged}
          onColumnPinned={columnStateChanged}
          onSortChanged={columnStateChanged}
          onGridReady={onGridReady}
          {...DEFAULT_AG_GRID_PAGINATION}
        />
        <AgGridTableOptions
          gridApi={gridApi}
          storageKey={COLUMN_STATE_STORAGE_KEY}
        />
      </div>
    </>
  );
};

const root = createRoot(document.getElementById('uploads-table'));
root.render(
  <UploadsTable/>
);
