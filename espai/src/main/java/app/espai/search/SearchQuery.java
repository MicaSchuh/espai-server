
package app.espai.search;

import java.util.LinkedList;
import java.util.List;

/**
 *
 * @author rborowski
 */
public class SearchQuery {

  private String keyword;
  private String query;
  
  private List<SearchFacet> facets = new LinkedList<>();
  private List<SearchStat> stats = new LinkedList<>();
  private int offset = 0;
  private int limit = 50;

  //<editor-fold defaultstate="collapsed" desc="Getters and Setters">
  /**
   * @return the keyword
   */
  public String getKeyword() {
    return keyword;
  }

  /**
   * @param keyword the keyword to set
   */
  public void setKeyword(String keyword) {
    this.keyword = keyword;
  }

  /**
   * @return the query
   */
  public String getQuery() {
    return query;
  }

  /**
   * @param query the query to set
   */
  public void setQuery(String query) {
    this.query = query;
  }

  /**
   * @return the facets
   */
  public List<SearchFacet> getFacets() {
    return facets;
  }

  /**
   * @param facets the facets to set
   */
  public void setFacets(List<SearchFacet> facets) {
    this.facets = facets;
  }

  /**
   * @return the stats
   */
  public List<SearchStat> getStats() {
    return stats;
  }

  /**
   * @param stats the stats to set
   */
  public void setStats(List<SearchStat> stats) {
    this.stats = stats;
  }

  /**
   * @return the offset
   */
  public int getOffset() {
    return offset;
  }

  /**
   * @param offset the offset to set
   */
  public void setOffset(int offset) {
    this.offset = offset;
  }

  /**
   * @return the limit
   */
  public int getLimit() {
    return limit;
  }

  /**
   * @param limit the limit to set
   */
  public void setLimit(int limit) {
    this.limit = limit;
  }
  //</editor-fold>

}
