/*
 * Click nbfs://nbhost/SystemFileSystem/Templates/Licenses/license-default.txt to change this license
 * Click nbfs://nbhost/SystemFileSystem/Templates/Classes/Class.java to edit this template
 */
package app.espai.search;

import app.espai.model.ProductionMetaField;
import java.util.LinkedList;
import org.apache.solr.client.solrj.SolrClient;
import org.apache.solr.client.solrj.impl.HttpJdkSolrClient;
import org.apache.solr.client.solrj.response.FacetField;
import org.apache.solr.client.solrj.response.FieldStatsInfo;
import org.apache.solr.client.solrj.response.QueryResponse;
import org.apache.solr.common.SolrInputDocument;
import rocks.xprs.runtime.db.DataItem;

/**
 *
 * @author rborowski
 */
public abstract class AbstractIndexManager<T extends DataItem> {
  
  public abstract SolrInputDocument convert(T entity);
  
  public String toFacetName(ProductionMetaField field) {
    switch (field.getFieldType()) {
      case BOOLEAN:
        return field.getName() + "_b";
      case DATE:
      case DATETIME:
        return field.getName() + "_dt";
      case DECIMAL:
        return field.getName() + "_f";
      case INTEGER:
        return field.getName() + "_i";
      case MULTILINE:
      case RICHTEXT:
        return field.getName() + "_txt";
      case TEXT:
        return field.getName() + "_s";
      case TAG:
        return field.getName() + "_ss";
      default:
        return field.getName() + "_s";
    }
  }
  
  protected SolrClient connect() {
    return new HttpJdkSolrClient.Builder("http://localhost:8983/solr")
            .useHttp1_1(true)
            .build();
  }
  
  protected void updateSearchQuery(QueryResponse response, 
          SearchQuery originalQuery, SearchQuery updatedSearchQuery) {
    
    updatedSearchQuery.setKeyword(originalQuery.getKeyword());
    updatedSearchQuery.setOffset(originalQuery.getOffset());
    updatedSearchQuery.setLimit(originalQuery.getLimit());
    updatedSearchQuery.setFacets(new LinkedList<>());
    updatedSearchQuery.setStats(new LinkedList<>());

    for (SearchFacet f : originalQuery.getFacets()) {
      SearchFacet updatedFacet = new SearchFacet();
      updatedFacet.setName(f.getName());
      updatedFacet.setLabel(f.getLabel());
      updatedFacet.setFieldType(f.getFieldType());
      updatedFacet.setAvailable(new LinkedList<>());
      updatedFacet.setSelected(new LinkedList<>());
      
      // ignore undefined facets
      FacetField facetField = response.getFacetField(f.getName());
      if (facetField == null) {
        continue;
      }
      
      for (FacetField.Count c : facetField.getValues()) {
        SearchFacetValue rv = new SearchFacetValue();
        rv.setName(c.getName());
        rv.setCount(c.getCount());
        updatedFacet.getAvailable().add(rv);
        
        // only add existing facet values to result
        if (f.getSelected().contains(c.getName())) {
          updatedFacet.getSelected().add(c.getName());
        }
      }
      
      updatedFacet.getAvailable().sort((f1, f2) 
              -> String.CASE_INSENSITIVE_ORDER.compare(f1.getName(), f2.getName()));

      updatedSearchQuery.getFacets().add(updatedFacet);
    }
    
    for (SearchStat s : originalQuery.getStats()) {
      SearchStat u = new SearchStat();
      u.setLabel(s.getLabel());
      u.setName(s.getName());
      u.setSelectedMin(s.getSelectedMin());
      u.setSelectedMax(s.getSelectedMax());
      if (response.getFieldStatsInfo().containsKey(s.getName())) {
        FieldStatsInfo stats = response.getFieldStatsInfo().get(s.getName());
        if (stats != null && stats.getMin() != null && stats.getMax() != null) {
          u.setMin((int) Math.floor((Double) stats.getMin()));
          u.setMax((int) Math.ceil((Double) stats.getMax()));
        }
      }
      updatedSearchQuery.getStats().add(u);
    }
  }

  
  
}
