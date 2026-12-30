/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

type BinaryValue = 0 | 1;

interface ResponseMsg {
  res: boolean;
  msg: string;
  color?: string;
  value?: string | Array<Todoitem> | Array<UnfinishedEntities> | Array<Upload> | Array<Categories> | object;
}

interface Categories {
  category_id: string;
  category: string;
  color: string;
}

interface Upload {
  id?: number;
  real_name: string;
  long_name: string;
}

interface Todoitem {
  id: number;
  body: string;
  creation_time: string;
}

interface UnfinishedEntities {
  id: number;
  title: string;
  steps: [string, string][];
}

interface CheckableItem {
  id: number;
  randomid: number;
}

interface Selected {
  experiments_categories: number[];
  experiments_status: number[];
  items_categories: number[];
  items_status: number[];
  items_tags: number[];
  experiments_tags: number[];
  users_experiments: number[];
  users_resources: number[];
  users_experiments_templates: number[];
  users_resources_templates: number[];
  tags: number[];
  userid: number;
  team: number;
  can: string;
  can_base: number;
}

enum Method {
  GET = 'GET',
  POST = 'POST',
  PATCH = 'PATCH',
  DELETE = 'DELETE',
}

// mirrors the BookingApprovalStatus php enum
enum BookingApprovalStatus {
  NoApproval = 0,
  Pending = 1,
  Approved = 2,
  Rejected = 3,
}

// mirrors the WebhookEvent php enum
enum WebhookEvent {
  ExperimentCreated = 'experiment.created',
  ExperimentUpdated = 'experiment.updated',
  ExperimentStatusChanged = 'experiment.status_changed',
  ItemCreated = 'item.created',
  ItemUpdated = 'item.updated',
  ItemStatusChanged = 'item.status_changed',
}

interface Webhook {
  id: number;
  name: string;
  url: string;
  events: string[];
  enabled: 0 | 1;
  consecutive_failures: number;
  last_error: string | null;
  disabled_at: string | null;
  // only there when reading a single webhook
  secret?: string;
}

enum ProcurementState {
  Pending = 10,
  Validated = 20,
  PartiallyReceived = 30,
  Received = 40,
  Archived = 50,
}

enum Action {
  Create = 'create',
  CreateFromString = 'createfromstring',
  Read = 'read',
  Update = 'update',
  Destroy = 'destroy',

  AccessKey = 'accesskey',
  Add = 'add',
  Archive = 'archive',
  Bloxberg = 'bloxberg',
  CancelRequestableAction = 'cancelrequestableaction',
  CreateProcurementRequest = 'createprocurementrequest',
  Disable2fa = 'disable2fa',
  Duplicate = 'duplicate',
  EmailBookers = 'emailbookers',
  EmailTeam = 'emailteam',
  Finish = 'finish',
  ForceLock = 'forcelock',
  ForceUnlock = 'forceunlock',
  Lock = 'lock',
  Notif = 'notif',
  NotifDestroy = 'notifdestroy',
  PatchUser2Team = 'patchuser2team',
  Pin = 'pin',
  RemoveExclusiveEditMode = 'removeexclusiveeditmode',
  Replace = 'replace',
  Restore = 'restore',
  RequestAction = 'requestaction',
  Review = 'review',
  SendOnboardingEmails = 'sendonboardingemails',
  SetNextCustomId = 'setnextcustomid',
  Sign = 'sign',
  Test = 'test',
  Timestamp = 'timestamp',
  Unarchive = 'unarchive',
  Unreference = 'unreference',
  UpdateEntries = 'updateentries',
  UpdateMetadataField = 'updatemetadatafield',
  UpdatePassword = 'updatepassword',
  UpdateTag = 'updatetag',
  UpdateOwner = 'updateowner',
  Validate = 'validate',
  // Dspace Actions
  GetCollections = 'getcollections',
  GetTypes = 'gettypes',
  // InvenioRDM Actions
  GetCommunities = 'getcommunities',
  GetResourceTypes = 'getresourcetypes',
  GetLicenses = 'getlicenses',
}

enum Model {
  Apikey = 'apikeys',
  AuditLogs = 'audit_logs',
  Comment = 'comments',
  Compounds = 'compounds',
  Config = 'config',
  FavTag = 'favtags',
  GhsStatements = 'ghs_statements',
  Idp = 'idps',
  IdpsSources = 'idps_sources',
  Ontologies = 'ontologies',
  OntologyProviders = 'ontology_providers',
  OntologyTerms = 'ontology_terms',
  ItemsStatus = 'items_status',
  Link = 'links',
  Notification = 'notifications',
  ExperimentsCategories = 'experiments_categories',
  ExperimentsStatus = 'experiments_status',
  ExtraFieldsKeys = 'extra_fields_keys',
  Sigkeys = 'sig_keys',
  Step = 'steps',
  Tag = 'tags',
  Team = 'teams',
  TeamGroup = 'teamgroups',
  Todolist = 'todolist',
  UnfinishedSteps = 'unfinishedsteps',
  Upload = 'uploads',
  User = 'users',
  User2Team = 'user2team',
}

enum LinkSubModel {
  CompoundsLinks = 'compounds_links',
  ExperimentsLinks = 'experiments_links',
  ItemsLinks = 'items_links',
}

// Match php enum EntityType
enum EntityType {
  Experiment = 'experiments',
  Item = 'items',
  ItemType = 'items_types',
  Template = 'experiments_templates',
  Other = 'other',
}

enum SingularEntityType {
  Experiment = 'experiment',
  Item = 'item',
  ItemType = 'item_type',
  Template = 'experiment_template',
  Other = 'other',
}

enum Target {
  All = 'all',
  Body = 'body',
  Comment = 'comments',
  ContentType = 'content_type',
  Customid = 'custom_id',
  Date = 'date',
  Deadline = 'deadline',
  DeadlineNotif = 'deadline_notif',
  Finished = 'finished',
  LinkedExperiments = 'experiments',
  LinkedItems = 'items',
  List = 'list',
  Member = 'member',
  Metadata = 'metadata',
  MetadataField = 'metadatafield',
  Passphrase = 'passphrase',
  Rating = 'rating',
  RealName = 'real_name',
  Sigkey = 'sigkeys',
  State = 'state',
  Title = 'title',
  UserId = 'userid',
  Team = 'team',
}

enum FileType {
  Csv = 'csv',
  Eln = 'eln',
  Html = 'html',
  Json = 'json',
  Ods = 'ods',
  Xls = 'xls',
  Xlsb = 'xlsb',
  Xlsx = 'xlsx',
}

interface Entity {
  type: EntityType;
  id: number;
}

export {
  Action,
  BookingApprovalStatus,
  EntityType,
  SingularEntityType,
  FileType,
  Method,
  Model,
  ProcurementState,
  LinkSubModel,
  Target,
  WebhookEvent,
};

// query params of the reaction search in show mode, read by ReactionSearch on the server
export const REACTION_SEARCH_PARAMS = ['reaction_q', 'reaction_structure', 'reaction_structure_type', 'reaction_exact', 'reaction_role', 'reaction_compound', 'reaction_item', 'reaction_key'];

export type PasswordLabels = {
  length: string;
  letters: string;
  digit: string;
  special: string;
  met: string;
  notMet: string;
  showPassword: string;
};

export type PasswordOptions = {
  minLength: number;
  complexity: number;
  pattern: string;
  title: string;
};

export type {
  BinaryValue,
  Categories,
  CheckableItem,
  Entity,
  ResponseMsg,
  Selected,
  Todoitem,
  UnfinishedEntities,
  Upload,
  Webhook,
};
